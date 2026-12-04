<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Data\InvalidPluginPackage;

/** Exposes invalid candidates only when the catalog source can classify them reliably. */
interface InvalidPluginPackageCatalog
{
    /** @return list<InvalidPluginPackage>|null Null means classification is unavailable. */
    public function invalidPackages(): ?array;
}
