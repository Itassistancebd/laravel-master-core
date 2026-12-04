<?php

namespace MasterCore\PluginRuntime\Data;

/** A safe, relative identity and Core reason code for one rejected package candidate. */
final readonly class InvalidPluginPackage
{
    public function __construct(
        public ?string $package,
        public ?string $version,
        public string $reasonCode,
    ) {}

    /** @return array{package: ?string, version: ?string, reason_code: string} */
    public function toArray(): array
    {
        return [
            'package' => $this->package,
            'version' => $this->version,
            'reason_code' => $this->reasonCode,
        ];
    }
}
