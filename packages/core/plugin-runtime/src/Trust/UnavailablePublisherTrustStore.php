<?php

namespace MasterCore\PluginRuntime\Trust;

use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;

/** Production default until an owner-approved trust source is configured. */
final class UnavailablePublisherTrustStore implements PublisherTrustStore
{
    public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
    {
        throw new \RuntimeException('Publisher trust store is unavailable.');
    }
}
