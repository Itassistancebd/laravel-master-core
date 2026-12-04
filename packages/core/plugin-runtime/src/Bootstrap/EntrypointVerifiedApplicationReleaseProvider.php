<?php

namespace MasterCore\PluginRuntime\Bootstrap;

use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;

final class EntrypointVerifiedApplicationReleaseProvider implements VerifiedApplicationReleaseProvider
{
    public function verifiedReleaseId(): ?string
    {
        if (! defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS')
            || constant('MASTER_CORE_RELEASE_VERIFICATION_STATUS') !== 'PRODUCTION_VERIFIED'
            || ! defined('MASTER_CORE_VERIFIED_RELEASE_ID')) {
            return null;
        }

        $releaseId = constant('MASTER_CORE_VERIFIED_RELEASE_ID');

        return is_string($releaseId)
            && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $releaseId) === 1
            ? $releaseId
            : null;
    }
}
