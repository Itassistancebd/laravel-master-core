<?php

namespace MasterCore\PluginRuntime\Data;

/** A successful bounded scan can contain both valid descriptors and invalid candidates. */
final readonly class PluginPackageDiscoveryResult
{
    /** @param list<PluginDescriptor> $plugins
     *  @param list<InvalidPluginPackage> $invalidPackages
     */
    public function __construct(
        public array $plugins,
        public array $invalidPackages,
    ) {}
}
