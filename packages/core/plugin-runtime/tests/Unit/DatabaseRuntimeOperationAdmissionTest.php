<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\RuntimeActor;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeOperationAdmissionResult;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStatus;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Operations\UnavailableRuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use Tests\TestCase;

final class DatabaseRuntimeOperationAdmissionTest extends TestCase
{
    private DatabaseRuntimeOperationAdmission $admission;

    private RuntimeLifecycleEligibilityVerifier $eligibility;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.plugin_runtime' => [...config('database.connections.sqlite'), 'database' => ':memory:']]);
        app('db')->purge('plugin_runtime');

        Schema::connection('plugin_runtime')->create('master_core_plugin_runtime', function ($table): void {
            $table->unsignedTinyInteger('singleton_id')->primary();
            $table->unsignedBigInteger('generation');
        });
        Schema::connection('plugin_runtime')->create('master_core_plugin_operations', function ($table): void {
            $table->char('operation_id', 36)->primary();
            $table->string('idempotency_key', 128);
            $table->string('operation_type', 16);
            $table->string('plugin_id', 128);
            $table->string('composer_package', 191);
            $table->string('package_version', 100);
            $table->char('package_content_sha256', 64);
            $table->char('manifest_sha256', 64);
            $table->string('application_release_id', 191);
            $table->char('request_fingerprint', 64);
            $table->unsignedBigInteger('expected_generation');
            $table->string('from_state', 8)->nullable();
            $table->string('to_state', 8)->nullable();
            $table->unsignedBigInteger('generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable();
            $table->string('actor_type', 16);
            $table->string('actor_id', 191);
            $table->string('result', 16);
            $table->string('reason_code', 64)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
        });
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert(['singleton_id' => 1, 'generation' => 7]);

        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->andReturn(new RuntimeActor('web_user', '42'));
        $this->eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $this->eligibility->shouldReceive('verify')->andReturn(RuntimeLifecycleEligibilityResult::eligible());
        $this->admission = new DatabaseRuntimeOperationAdmission(app('db'), $actors, $this->eligibility);
    }

    public function test_admission_persists_exact_identity_and_replays_idempotently(): void
    {
        $request = $this->request();

        $first = $this->admission->admit($request);
        $replay = $this->admission->admit($request);

        self::assertInstanceOf(RuntimeOperationAdmissionResult::class, $first);
        self::assertSame(RuntimeOperationStatus::Admitted, $first->status);
        self::assertFalse($first->replayed);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $first->operationId);
        self::assertTrue($replay->replayed);
        self::assertSame($first->operationId, $replay->operationId);
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->count());
        self::assertSame($request->fingerprint(), DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('request_fingerprint'));
    }

    public function test_conflicting_replay_is_rejected(): void
    {
        $this->admission->admit($this->request());

        $this->expectException(RuntimeOperationAdmissionException::class);
        $this->admission->admit($this->request(packageVersion: '1.0.1'));
    }

    public function test_exact_replay_returns_the_original_operation_after_generation_advances(): void
    {
        $request = $this->request();
        $first = $this->admission->admit($request);
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => 8]);

        $replay = $this->admission->admit($request);

        self::assertTrue($replay->replayed);
        self::assertSame($first->operationId, $replay->operationId);
    }

    public function test_stale_generation_is_rejected_before_admission(): void
    {
        $this->expectException(RuntimeOperationAdmissionException::class);
        $this->admission->admit($this->request(expectedGeneration: 6));
    }

    public function test_missing_trusted_web_actor_fails_closed(): void
    {
        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->once()->andReturnNull();
        $admission = new DatabaseRuntimeOperationAdmission(app('db'), $actors, $this->eligibility);

        $this->expectException(RuntimeOperationAdmissionException::class);
        $admission->admit($this->request());
    }

    public function test_conflicting_actor_cannot_replay_another_operators_operation(): void
    {
        $this->admission->admit($this->request());
        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->andReturn(new RuntimeActor('web_user', '43'));
        $admission = new DatabaseRuntimeOperationAdmission(app('db'), $actors, $this->eligibility);

        $this->expectException(RuntimeOperationAdmissionException::class);
        $admission->admit($this->request());
    }

    public function test_unavailable_production_eligibility_verifier_fails_closed(): void
    {
        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->andReturn(new RuntimeActor('web_user', '42'));
        $admission = new DatabaseRuntimeOperationAdmission(app('db'), $actors, new UnavailableRuntimeLifecycleEligibilityVerifier);

        $this->expectException(RuntimeOperationAdmissionException::class);
        $admission->admit($this->request());
    }

    private function request(string $packageVersion = '1.0.0', int $expectedGeneration = 7): RuntimeLifecycleRequest
    {
        return new RuntimeLifecycleRequest(
            'request-1', RuntimeOperationType::Activate,
            'com.example.billing', 'example/master-core-plugin-billing', $packageVersion,
            str_repeat('a', 64), str_repeat('b', 64), 'release-1', $expectedGeneration,
        );
    }
}
