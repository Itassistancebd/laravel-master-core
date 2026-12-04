<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Publication\PublicationBinding;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityService;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityStatus;
use MasterCore\PluginRuntime\Publication\PublicationPackageFactsFactory;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Tests\Fixtures\PublicationPackageFixture;
use PHPUnit\Framework\TestCase;

final class PublicationContractsTest extends TestCase
{
    private PublicationPackageFixture $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new PublicationPackageFixture;
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->clean();
        }
        parent::tearDown();
    }

    public function test_versioned_binding_is_deterministic_and_covers_every_component_and_null_marker(): void
    {
        $hash = str_repeat('a', 64);
        $binding = new PublicationBinding('com.example.demo', PublicationPackageFixture::IDENTITY, '1.0.0', $hash, null, null);
        $again = new PublicationBinding('com.example.demo', PublicationPackageFixture::IDENTITY, '1.0.0', $hash, null, null);

        self::assertSame($binding->sha256, $again->sha256);
        self::assertTrue($binding->exactlyMatches($again));
        self::assertNotSame($binding->sha256, (new PublicationBinding('com.example.demo', PublicationPackageFixture::IDENTITY, '1.0.0', str_repeat('b', 64), null, null))->sha256);
        self::assertNotSame($binding->sha256, (new PublicationBinding('com.example.demo', PublicationPackageFixture::IDENTITY, '1.0.0', $hash, 'publisher', 'key'))->sha256);
    }

    public function test_capture_rechecks_signed_package_and_builds_bounded_allowlisted_facts(): void
    {
        $descriptor = $this->fixture->descriptor();
        $facts = $this->factory()->capture($descriptor);

        self::assertSame('valid', $facts->signatureStatus);
        self::assertSame('trusted', $facts->publisherTrustStatus);
        self::assertSame('compatible', $facts->compatibilityStatus);
        self::assertSame('satisfied', $facts->dependencyStatus);
        self::assertSame(['schema_version', 'id', 'name', 'version', 'core_api'], array_keys($facts->manifestSnapshot));
        self::assertSame([['id' => 'com.example.demo.view', 'description' => 'View demo records']], $facts->permissionSnapshot);
        self::assertArrayNotHasKey('configuration', $facts->manifestSnapshot);
        self::assertArrayNotHasKey('packageRoot', $facts->manifestSnapshot);
    }

    public function test_incompatible_and_unsatisfied_packages_are_snapshotted_as_blocked(): void
    {
        $incompatible = $this->factory()->capture($this->fixture->descriptor(coreApi: '^2.0'));
        $unsatisfied = $this->factory()->capture($this->fixture->descriptor(dependencies: [
            'composer' => ['missing/vendor-package' => '^1.0'],
            'plugins' => [],
        ]));

        self::assertSame('incompatible', $incompatible->compatibilityStatus);
        self::assertSame('blocked', $unsatisfied->dependencyStatus);
    }

    public function test_eligibility_is_publication_specific_and_fails_closed_when_unapproved_or_unavailable(): void
    {
        $descriptor = $this->fixture->descriptor();
        $factory = $this->factory();
        $repository = \Mockery::mock(PublicationRepository::class);
        $repository->shouldReceive('findApproved')->once()->andReturn(null);
        $pending = (new PublicationEligibilityService($repository, $factory))->evaluate($descriptor);
        self::assertSame(PublicationEligibilityStatus::Blocked, $pending->status);
        self::assertSame('publication_not_approved', $pending->reasonCode);

        $repository = \Mockery::mock(PublicationRepository::class);
        $repository->shouldReceive('findApproved')->once()->andThrow(new \RuntimeException('fixture failure'));
        $unavailable = (new PublicationEligibilityService($repository, $factory))->evaluate($descriptor);
        self::assertSame(PublicationEligibilityStatus::Unavailable, $unavailable->status);
        self::assertSame('publication_state_unavailable', $unavailable->reasonCode);
    }

    private function factory(): PublicationPackageFactsFactory
    {
        return new PublicationPackageFactsFactory(
            new CanonicalPackageContentHasher,
            new PluginManifestValidator,
            $this->fixture->signatureVerifier(),
        );
    }
}
