<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use MasterCore\PluginRuntime\Operations\RuntimeLeaseToken;
use Tests\TestCase;

final class PersistentRuntimeLeaseManagerTest extends TestCase
{
    private PersistentRuntimeLeaseManager $leases;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.plugin_runtime' => [...config('database.connections.sqlite'), 'database' => ':memory:']]);
        app('db')->purge('plugin_runtime');
        Schema::connection('plugin_runtime')->create('master_core_plugin_runtime', function (Blueprint $table): void {
            $table->unsignedTinyInteger('singleton_id')->primary();
            $table->unsignedBigInteger('generation');
        });
        Schema::connection('plugin_runtime')->create('master_core_plugin_deployment_lease', function (Blueprint $table): void {
            $table->unsignedTinyInteger('lease_id')->primary();
            $table->string('owner_id')->nullable();
            $table->string('operation_id')->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->unsignedBigInteger('fencing_token')->default(0);
            $table->dateTime('updated_at', 6);
        });
        Schema::connection('plugin_runtime')->create('master_core_plugin_operations', function (Blueprint $table): void {
            $table->string('operation_id')->primary();
            $table->string('result');
            $table->unsignedBigInteger('fencing_token')->nullable();
            $table->dateTime('updated_at', 6);
        });
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert(['singleton_id' => 1, 'generation' => 0]);
        DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->insert([
            'lease_id' => 1, 'owner_id' => null, 'operation_id' => null, 'expires_at' => null, 'fencing_token' => 0, 'updated_at' => now()->utc(),
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->insert([
            'operation_id' => 'operation-a', 'result' => 'admitted', 'fencing_token' => null, 'updated_at' => now()->utc(),
        ]);
        $this->leases = new PersistentRuntimeLeaseManager(app('db'));
    }

    public function test_acquire_advances_the_persistent_fence_and_prevents_second_owner(): void
    {
        $token = $this->leases->acquire('operation-a');
        self::assertSame(1, $token->fencingToken);
        self::assertSame($token->ownerId, DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('owner_id'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('fencing_token'));
        try {
            $this->leases->acquire('operation-a');
            self::fail('Occupied lease was acquired twice.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('lease_reconciliation_required', $exception->reasonCode);
        }

        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->insert([
            'operation_id' => 'operation-b', 'result' => 'admitted', 'fencing_token' => null, 'updated_at' => now()->utc(),
        ]);
        try {
            $this->leases->acquire('operation-b');
            self::fail('A different operation silently took over the occupied lease.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('lease_reconciliation_required', $exception->reasonCode);
        }
    }

    public function test_expired_lease_cannot_be_renewed_or_taken_over(): void
    {
        $token = $this->leases->acquire('operation-a');
        DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'expires_at' => now()->subSecond()->format('Y-m-d H:i:s.u'),
            'updated_at' => now()->subSeconds(31)->format('Y-m-d H:i:s.u'),
        ]);
        try {
            $this->leases->renew($token);
            self::fail('Expired lease renewed.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('lease_fence_lost', $exception->reasonCode);
        }
        try {
            $this->leases->acquire('operation-a');
            self::fail('Expired lease was silently taken over.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('lease_reconciliation_required', $exception->reasonCode);
        }
    }

    public function test_renewal_is_allowed_at_the_approved_interval_before_expiry(): void
    {
        $token = $this->leases->acquire('operation-a');
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->where('operation_id', 'operation-a')->update(['result' => 'running']);
        DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'updated_at' => now()->subSeconds(29)->format('Y-m-d H:i:s.u'),
            'expires_at' => now()->addSeconds(60)->format('Y-m-d H:i:s.u'),
        ]);
        try {
            $this->leases->renew($token);
            self::fail('Lease renewal before the approved 30-second interval must fail.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('lease_renewal_too_early', $exception->reasonCode);
        }

        DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'updated_at' => now()->subSeconds(31)->format('Y-m-d H:i:s.u'),
            'expires_at' => now()->addSeconds(60)->format('Y-m-d H:i:s.u'),
        ]);
        self::assertSame($token->fencingToken, $this->leases->renew($token)->fencingToken);
        self::assertGreaterThan(40, now()->diffInSeconds(DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('expires_at')));
    }

    public function test_assert_held_rejects_a_stale_fencing_token(): void
    {
        $token = $this->leases->acquire('operation-a');
        $stale = new RuntimeLeaseToken($token->ownerId, $token->operationId, $token->fencingToken - 1);
        $connection = DB::connection('plugin_runtime');
        $connection->transaction(function () use ($connection, $stale): void {
            $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
            try {
                $this->leases->assertHeldOn($connection, $stale);
                self::fail('Stale fence validated.');
            } catch (RuntimeOperationAdmissionException $exception) {
                self::assertSame('lease_fence_lost', $exception->reasonCode);
            }
        });
    }

    public function test_terminal_operation_can_release_lease_without_resetting_fence(): void
    {
        $token = $this->leases->acquire('operation-a');
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->where('operation_id', 'operation-a')->update(['result' => 'succeeded']);
        $this->leases->release($token);
        self::assertNull(DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('owner_id'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('fencing_token'));
    }
}
