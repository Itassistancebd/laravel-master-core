<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Trust\PublisherKeyRecord;

/** Read-only boundary. Implementations must validate records and fail closed on errors. */
interface PublisherTrustStore
{
    public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord;
}
