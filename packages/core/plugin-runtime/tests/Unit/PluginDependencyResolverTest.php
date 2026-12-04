<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Dependencies\PluginDependencyResolver;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use PHPUnit\Framework\TestCase;

final class PluginDependencyResolverTest extends TestCase
{
    public function test_semver_prerelease_identifiers_follow_semver_order_and_ignore_build_metadata(): void
    {
        self::assertTrue(VersionConstraint::satisfies('1.0.0-1', '<1.0.0-alpha'));
        self::assertFalse(VersionConstraint::satisfies('1.0.0-alpha', '<1.0.0-1'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0-alpha.2', '<1.0.0-alpha.10'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0-alpha', '<1.0.0'));
        self::assertTrue(VersionConstraint::satisfies('1.0.0+build.1', '=1.0.0+build.2'));
        self::assertTrue(VersionConstraint::satisfies('999999999999999999999.0.0', '>999999999999999999998.0.0'));
    }

    public function test_assessment_preserves_catalog_and_orders_satisfied_dependencies_first(): void
    {
        $dependent = $this->descriptor('com.example.app', '2.0.0', ['com.example.base' => '^1.0']);
        $base = $this->descriptor('com.example.base', '1.2.0');

        $result = (new PluginDependencyResolver)->assess([$dependent, $base]);

        self::assertSame(['com.example.base', 'com.example.app'], array_map(static fn (PluginDescriptor $plugin): string => $plugin->manifest->id, $result));
        self::assertSame(['satisfied', 'satisfied'], array_map(static fn (PluginDescriptor $plugin): string => $plugin->dependencyStatus, $result));
    }

    public function test_assessment_reports_missing_dependency_without_hiding_package(): void
    {
        $dependent = $this->descriptor('com.example.app', '2.0.0', ['com.example.missing' => '^1.0']);

        $result = (new PluginDependencyResolver)->assess([$dependent]);

        self::assertCount(1, $result);
        self::assertSame('blocked', $result[0]->dependencyStatus);
        self::assertSame([ManifestErrorCode::DEPENDENCY_MISSING], $result[0]->dependencyIssues);
    }

    public function test_assessment_marks_cycle_members_and_dependents_blocked(): void
    {
        $first = $this->descriptor('com.example.first', '1.0.0', ['com.example.second' => '^1.0']);
        $second = $this->descriptor('com.example.second', '1.0.0', ['com.example.first' => '^1.0']);
        $consumer = $this->descriptor('com.example.consumer', '1.0.0', ['com.example.first' => '^1.0']);

        $result = (new PluginDependencyResolver)->assess([$consumer, $second, $first]);
        $byId = [];
        foreach ($result as $plugin) {
            $byId[$plugin->manifest->id] = $plugin;
        }

        self::assertSame('blocked', $byId['com.example.first']->dependencyStatus);
        self::assertContains(ManifestErrorCode::DEPENDENCY_CYCLE, $byId['com.example.first']->dependencyIssues);
        self::assertSame('blocked', $byId['com.example.second']->dependencyStatus);
        self::assertContains(ManifestErrorCode::DEPENDENCY_CYCLE, $byId['com.example.second']->dependencyIssues);
        self::assertSame('blocked', $byId['com.example.consumer']->dependencyStatus);
        self::assertContains(ManifestErrorCode::DEPENDENCY_NOT_ELIGIBLE, $byId['com.example.consumer']->dependencyIssues);
    }

    public function test_host_composer_version_accepts_one_v_prefix_but_rejects_ambiguous_multiple_prefixes(): void
    {
        $manifest = new PluginManifest(1, 'com.example.app', 'App', null, '1.0.0', '^1.0',
            ['composer' => ['example/library' => '^1.0'], 'plugins' => []], [], [], null);
        $plugin = new PluginDescriptor($manifest, 'example/master-core-plugin-app', '1.0.0',
            sys_get_temp_dir(), str_repeat('a', 64), []);
        $resolver = new PluginDependencyResolver;

        self::assertSame('satisfied', $resolver->assess([$plugin], ['example/library' => 'v1.2.0'])[0]->dependencyStatus);
        self::assertCount(1, $resolver->resolve([$plugin], ['example/library' => 'v1.2.0']));

        $blocked = $resolver->assess([$plugin], ['example/library' => 'vv1.2.0'])[0];
        self::assertSame('blocked', $blocked->dependencyStatus);
        self::assertSame([ManifestErrorCode::DEPENDENCY_INCOMPATIBLE], $blocked->dependencyIssues);
        try {
            $resolver->resolve([$plugin], ['example/library' => 'vv1.2.0']);
            self::fail('Ambiguous Composer version was accepted.');
        } catch (PluginValidationException $exception) {
            self::assertSame(ManifestErrorCode::DEPENDENCY_INCOMPATIBLE, $exception->errorCode);
        }
    }

    public function test_unsupported_wildcard_constraint_cannot_be_interpreted_as_a_broader_range(): void
    {
        $resolver = new PluginDependencyResolver;
        $validManifest = new PluginManifest(1, 'com.example.app', 'App', null, '1.0.0', '^1.0',
            ['composer' => ['example/library' => '1.x'], 'plugins' => []], [], [], null);
        $validPlugin = new PluginDescriptor($validManifest, 'example/master-core-plugin-app', '1.0.0',
            sys_get_temp_dir(), str_repeat('a', 64), []);
        self::assertSame('satisfied', $resolver->assess([$validPlugin], ['example/library' => '1.2.0'])[0]->dependencyStatus);

        foreach (['1.x.2', '1.x.*'] as $constraint) {
            $manifest = new PluginManifest(1, 'com.example.app', 'App', null, '1.0.0', '^1.0',
                ['composer' => ['example/library' => $constraint], 'plugins' => []], [], [], null);
            $plugin = new PluginDescriptor($manifest, 'example/master-core-plugin-app', '1.0.0',
                sys_get_temp_dir(), str_repeat('a', 64), []);
            $assessment = $resolver->assess([$plugin], ['example/library' => '1.2.0']);
            self::assertSame('blocked', $assessment[0]->dependencyStatus);
            self::assertSame([ManifestErrorCode::DEPENDENCY_INCOMPATIBLE], $assessment[0]->dependencyIssues);
        }
    }

    private function descriptor(string $id, string $version, array $pluginDependencies = []): PluginDescriptor
    {
        $manifest = new PluginManifest(
            1,
            $id,
            $id,
            null,
            $version,
            '^1.0',
            ['composer' => [], 'plugins' => $pluginDependencies],
            [],
            [],
            null,
        );

        return new PluginDescriptor($manifest, 'example/master-core-plugin-'.str_replace('.', '-', $id), $version, sys_get_temp_dir(), str_repeat('a', 64), []);
    }
}
