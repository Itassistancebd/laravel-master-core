<?php

namespace MasterCore\PluginRuntime\Trust;

final readonly class PublisherKeyRecord
{
    public function __construct(
        public string $publisherId,
        public string $keyId,
        public string $publicKeyPem,
        public string $publisherStatus = 'active',
        public string $keyStatus = 'active',
    ) {}
}
