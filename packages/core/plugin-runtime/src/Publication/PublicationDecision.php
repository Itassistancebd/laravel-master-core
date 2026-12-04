<?php

namespace MasterCore\PluginRuntime\Publication;

use Carbon\CarbonImmutable;

final readonly class PublicationDecision
{
    public function __construct(
        public string $id,
        public string $requestId,
        public int $revision,
        public PublicationAction $action,
        public ?PublicationStatus $fromState,
        public PublicationStatus $toState,
        public PublicationActor $actor,
        public ?PublicationReasonCode $reasonCode,
        public CarbonImmutable $createdAt,
    ) {}
}
