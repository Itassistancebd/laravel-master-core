<?php

namespace MasterCore\PluginRuntime\Dependencies;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;

final class PluginDependencyResolver
{
    /**
     * Assess every package independently and return a stable dependency-first listing.
     * A blocked package remains visible in the catalog with machine-readable reason codes.
     * No package is activated or persisted by this operation.
     *
     * @param list<PluginDescriptor> $plugins
     * @param array<string, string> $installedComposerVersions
     * @return list<PluginDescriptor>
     */
    public function assess(array $plugins, array $installedComposerVersions = []): array
    {
        $byId = [];
        foreach ($plugins as $plugin) {
            if (! $plugin instanceof PluginDescriptor) {
                throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_INVALID);
            }
            $id = $plugin->manifest->id;
            if (isset($byId[$id])) {
                throw new PluginValidationException(ManifestErrorCode::DUPLICATE_PLUGIN_ID);
            }
            $byId[$id] = $plugin;
        }
        ksort($byId, SORT_STRING);

        $issues = [];
        foreach ($byId as $id => $plugin) {
            $issues[$id] = [];
            foreach ($plugin->manifest->dependencies['composer'] as $name => $constraint) {
                $version = $installedComposerVersions[$name] ?? null;
                if (! is_string($version)) {
                    $issues[$id][] = ManifestErrorCode::DEPENDENCY_MISSING;
                } elseif (! VersionConstraint::satisfies(str_starts_with($version, 'v') ? substr($version, 1) : $version, $constraint)) {
                    $issues[$id][] = ManifestErrorCode::DEPENDENCY_INCOMPATIBLE;
                }
            }
            foreach ($plugin->manifest->dependencies['plugins'] as $dependencyId => $constraint) {
                $dependency = $byId[$dependencyId] ?? null;
                if (! $dependency instanceof PluginDescriptor) {
                    $issues[$id][] = ManifestErrorCode::DEPENDENCY_MISSING;
                } elseif (! VersionConstraint::satisfies($dependency->manifest->version, $constraint)) {
                    $issues[$id][] = ManifestErrorCode::DEPENDENCY_INCOMPATIBLE;
                }
            }
            $issues[$id] = array_values(array_unique($issues[$id]));
        }

        $visited = [];
        $visiting = [];
        $stack = [];
        $cycleIds = [];
        $orderedIds = [];
        $visit = function (string $id) use (&$visit, &$visited, &$visiting, &$stack, &$cycleIds, &$orderedIds, $byId): void {
            if (isset($visited[$id])) {
                return;
            }
            if (isset($visiting[$id])) {
                $start = array_search($id, $stack, true);
                foreach (array_slice($stack, $start === false ? 0 : $start) as $cycleId) {
                    $cycleIds[$cycleId] = true;
                }
                return;
            }
            $visiting[$id] = true;
            $stack[] = $id;
            foreach ($byId[$id]->manifest->dependencies['plugins'] as $dependencyId => $_constraint) {
                if (isset($byId[$dependencyId])) {
                    $visit($dependencyId);
                }
            }
            array_pop($stack);
            unset($visiting[$id]);
            $visited[$id] = true;
            $orderedIds[] = $id;
        };
        foreach (array_keys($byId) as $id) {
            $visit($id);
        }

        $assessed = [];
        foreach ($orderedIds as $id) {
            if (isset($cycleIds[$id])) {
                $issues[$id][] = ManifestErrorCode::DEPENDENCY_CYCLE;
            }
            foreach ($byId[$id]->manifest->dependencies['plugins'] as $dependencyId => $_constraint) {
                if (isset($issues[$dependencyId]) && $issues[$dependencyId] !== []) {
                    $issues[$id][] = ManifestErrorCode::DEPENDENCY_NOT_ELIGIBLE;
                }
            }
            $issues[$id] = array_values(array_unique($issues[$id]));
            $assessed[$id] = $byId[$id]->withDependencyAssessment(
                $issues[$id] === [] ? 'satisfied' : 'blocked',
                $issues[$id],
            );
        }

        return array_values($assessed);
    }

    /**
     * Returns descriptors in deterministic dependency-first order. This only validates available
     * package metadata; it does not activate plugins or persist status.
     *
     * @param list<PluginDescriptor> $plugins
     * @param array<string, string> $installedComposerVersions
     * @return list<PluginDescriptor>
     */
    public function resolve(array $plugins, array $installedComposerVersions = []): array
    {
        foreach ($this->assess($plugins, $installedComposerVersions) as $plugin) {
            if ($plugin->dependencyStatus !== 'satisfied') {
                throw new PluginValidationException($plugin->dependencyIssues[0]);
            }
        }
        $byId = [];
        foreach ($plugins as $plugin) {
            $id = $plugin->manifest->id;
            if (isset($byId[$id])) {
                throw new PluginValidationException(ManifestErrorCode::DUPLICATE_PLUGIN_ID);
            }
            $byId[$id] = $plugin;
        }
        ksort($byId, SORT_STRING);

        $visited = [];
        $visiting = [];
        $ordered = [];
        $visit = function (string $id) use (&$visit, &$visited, &$visiting, &$ordered, $byId, $installedComposerVersions): void {
            if (isset($visited[$id])) {
                return;
            }
            if (isset($visiting[$id])) {
                throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_CYCLE);
            }
            $plugin = $byId[$id] ?? null;
            if (! $plugin instanceof PluginDescriptor) {
                throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_INVALID);
            }
            $visiting[$id] = true;
            foreach ($plugin->manifest->dependencies['composer'] as $name => $constraint) {
                $version = $installedComposerVersions[$name] ?? null;
                if (! is_string($version)) {
                    throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_MISSING);
                }
                if (! VersionConstraint::satisfies(str_starts_with($version, 'v') ? substr($version, 1) : $version, $constraint)) {
                    throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_INCOMPATIBLE);
                }
            }
            foreach ($plugin->manifest->dependencies['plugins'] as $dependencyId => $constraint) {
                $dependency = $byId[$dependencyId] ?? null;
                if (! $dependency instanceof PluginDescriptor) {
                    throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_MISSING);
                }
                if (! VersionConstraint::satisfies($dependency->manifest->version, $constraint)) {
                    throw new PluginValidationException(ManifestErrorCode::DEPENDENCY_INCOMPATIBLE);
                }
                $visit($dependencyId);
            }
            unset($visiting[$id]);
            $visited[$id] = true;
            $ordered[] = $plugin;
        };

        foreach (array_keys($byId) as $id) {
            $visit($id);
        }

        return $ordered;
    }
}
