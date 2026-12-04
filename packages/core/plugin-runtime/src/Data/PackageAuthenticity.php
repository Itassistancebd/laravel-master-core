<?php

namespace MasterCore\PluginRuntime\Data;

final readonly class PackageAuthenticity
{
    public function __construct(
        public string $discovered = 'yes',
        public string $manifest = 'valid',
        public string $signaturePresent = 'no',
        public string $signature = 'missing',
        public string $publisherIdentified = 'no',
        public ?string $publisherId = null,
        public ?string $keyId = null,
        public string $publisherTrust = 'unknown',
        public ?string $reason = null,
        public string $futureActivationEligibility = 'ineligible',
    ) {}
}
