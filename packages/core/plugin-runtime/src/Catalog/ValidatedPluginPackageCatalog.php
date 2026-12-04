<?php

namespace MasterCore\PluginRuntime\Catalog;

use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Data\InvalidPluginPackage;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Exceptions\PluginCatalogUnavailableException;
use MasterCore\PluginRuntime\Registry\PluginRegistry;
use Throwable;

/** Lazily builds an all-or-nothing catalog from the isolated data-only package store. */
final class ValidatedPluginPackageCatalog implements PluginCatalog, InvalidPluginPackageCatalog
{
    private bool $attempted = false;

    private ?PluginRegistry $registry = null;

    /** @var list<InvalidPluginPackage>|null */
    private ?array $invalidPackages = null;

    public function __construct(
        private readonly IsolatedPluginPackageDiscovery $discovery,
        private readonly string $packageStore,
        private readonly string $installedJsonPath,
        private readonly string $vendorDirectory,
    ) {}

    /** @return list<PluginDescriptor> */
    public function all(): array
    {
        return $this->catalog()->all();
    }

    public function find(string $pluginId): ?PluginDescriptor
    {
        return $this->catalog()->find($pluginId);
    }

    /** @return list<InvalidPluginPackage>|null */
    public function invalidPackages(): ?array
    {
        $this->catalog();

        return $this->invalidPackages;
    }

    private function catalog(): PluginRegistry
    {
        if (! $this->attempted) {
            $this->attempted = true;

            try {
                $registry = new PluginRegistry;
                $result = $this->discovery->discoverWithClassification($this->packageStore, $this->installedJsonPath, $this->vendorDirectory);
                foreach ($result->plugins as $descriptor) {
                    $registry->add($descriptor);
                }
                $this->registry = $registry;
                $this->invalidPackages = $result->invalidPackages;
            } catch (Throwable) {
                // Do not retain source exceptions, package paths, or filesystem details.
                $this->registry = null;
                $this->invalidPackages = null;
            }
        }

        if ($this->registry === null) {
            throw PluginCatalogUnavailableException::unavailable();
        }

        return $this->registry;
    }
}
