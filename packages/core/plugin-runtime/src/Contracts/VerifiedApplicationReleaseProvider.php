<?php

namespace MasterCore\PluginRuntime\Contracts;

interface VerifiedApplicationReleaseProvider
{
    /** Returns the release ID proven by the standalone entrypoint gate, or null outside that proof. */
    public function verifiedReleaseId(): ?string;
}
