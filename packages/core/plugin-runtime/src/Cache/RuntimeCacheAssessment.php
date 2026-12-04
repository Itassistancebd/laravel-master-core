<?php

namespace MasterCore\PluginRuntime\Cache;

final readonly class RuntimeCacheAssessment
{
    /** @param list<string> $invalidationPlan */
    public function __construct(
        public RuntimeCacheAssessmentStatus $status,
        public string $reasonCode,
        public array $invalidationPlan = [],
    ) {}
}
