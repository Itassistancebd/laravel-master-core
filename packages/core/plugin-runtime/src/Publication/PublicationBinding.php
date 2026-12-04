<?php

namespace MasterCore\PluginRuntime\Publication;

use InvalidArgumentException;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;

final readonly class PublicationBinding
{
    public string $sha256;

    public function __construct(
        public string $pluginId,
        public string $packageIdentity,
        public string $packageVersion,
        public string $contentSha256,
        public ?string $publisherId,
        public ?string $keyId,
    ) {
        if (! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $pluginId)
            || ! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $packageIdentity)
            || strlen($packageIdentity) > 191
            || ! VersionConstraint::isVersion($packageVersion)
            || ! preg_match('/^[a-f0-9]{64}$/D', $contentSha256)
            || ($publisherId !== null && ! preg_match('/^[a-z0-9][a-z0-9._-]{1,127}$/D', $publisherId))
            || ($keyId !== null && ! preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $keyId))
            || (($publisherId === null) !== ($keyId === null))) {
            throw new InvalidArgumentException('Publication package binding is invalid.');
        }

        $this->sha256 = hash('sha256', json_encode([
            'format' => 'master-core-plugin-publication-binding-v1',
            'plugin_id' => $pluginId,
            'package_identity' => $packageIdentity,
            'package_version' => $packageVersion,
            'content_sha256' => $contentSha256,
            'publisher_id' => ['is_null' => $publisherId === null, 'value' => $publisherId],
            'key_id' => ['is_null' => $keyId === null, 'value' => $keyId],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** @return array{plugin_id:string,package_identity:string,package_version:string,content_sha256:string,publisher_id:?string,key_id:?string,binding_sha256:string} */
    public function toArray(): array
    {
        return [
            'plugin_id' => $this->pluginId,
            'package_identity' => $this->packageIdentity,
            'package_version' => $this->packageVersion,
            'content_sha256' => $this->contentSha256,
            'publisher_id' => $this->publisherId,
            'key_id' => $this->keyId,
            'binding_sha256' => $this->sha256,
        ];
    }

    public function exactlyMatches(self $other): bool
    {
        return $this->pluginId === $other->pluginId
            && $this->packageIdentity === $other->packageIdentity
            && $this->packageVersion === $other->packageVersion
            && hash_equals($this->contentSha256, $other->contentSha256)
            && $this->publisherId === $other->publisherId
            && $this->keyId === $other->keyId
            && hash_equals($this->sha256, $other->sha256);
    }
}
