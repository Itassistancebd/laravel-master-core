<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\RuntimeActor;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use PHPUnit\Framework\TestCase;

final class DatabaseRuntimeOperationAdmissionDependencyFailureTest extends TestCase
{
    public function test_actor_provider_failure_is_generic_and_never_opens_a_database_connection(): void
    {
        $actors = $this->createMock(RuntimeActorProvider::class);
        $actors->expects(self::once())->method('currentActor')->willThrowException(new \RuntimeException('private actor diagnostic'));
        $eligibility = $this->createMock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->expects(self::never())->method('verify');

        $this->assertUnavailableWithoutDatabase($actors, $eligibility);
    }

    public function test_eligibility_provider_failure_is_generic_and_never_opens_a_database_connection(): void
    {
        $actors = $this->createMock(RuntimeActorProvider::class);
        $actors->expects(self::once())->method('currentActor')->willReturn(new RuntimeActor('web_user', '42'));
        $eligibility = $this->createMock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->expects(self::once())->method('verify')->willThrowException(new \RuntimeException('private eligibility diagnostic'));

        $this->assertUnavailableWithoutDatabase($actors, $eligibility);
    }

    public function test_typed_eligibility_rejection_keeps_its_approved_reason_without_database_access(): void
    {
        $actors = $this->createMock(RuntimeActorProvider::class);
        $actors->method('currentActor')->willReturn(new RuntimeActor('web_user', '42'));
        $eligibility = $this->createMock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->method('verify')->willReturn(RuntimeLifecycleEligibilityResult::rejected('package_identity_mismatch'));
        $database = $this->createMock(DatabaseManager::class);
        $database->expects(self::never())->method('connection');

        try {
            (new DatabaseRuntimeOperationAdmission($database, $actors, $eligibility))->admit($this->request());
            self::fail('Rejected eligibility must not admit an operation.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('package_identity_mismatch', $exception->reasonCode);
        }
    }

    private function assertUnavailableWithoutDatabase(RuntimeActorProvider $actors, RuntimeLifecycleEligibilityVerifier $eligibility): void
    {
        $database = $this->createMock(DatabaseManager::class);
        $database->expects(self::never())->method('connection');

        try {
            (new DatabaseRuntimeOperationAdmission($database, $actors, $eligibility))->admit($this->request());
            self::fail('Unavailable admission evidence must reject the operation.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_admission_unavailable', $exception->reasonCode);
            self::assertStringNotContainsString('private', $exception->getMessage());
        }
    }

    private function request(): RuntimeLifecycleRequest
    {
        return new RuntimeLifecycleRequest('request-1', RuntimeOperationType::Activate,
            'com.example.billing', 'example/master-core-plugin-billing', '1.0.0',
            str_repeat('a', 64), str_repeat('b', 64), 'release-1', 0);
    }
}
