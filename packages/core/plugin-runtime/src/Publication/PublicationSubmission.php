<?php

namespace MasterCore\PluginRuntime\Publication;

use Carbon\CarbonImmutable;

final readonly class PublicationSubmission
{
    /** @param list<PublicationDecision> $decisions */
    public function __construct(
        public string $id,
        public string $requestId,
        public PublicationPackageFacts $package,
        public PublicationStatus $status,
        public int $rowVersion,
        public PublicationActor $submitter,
        public ?CarbonImmutable $submittedAt,
        public ?CarbonImmutable $reviewStartedAt,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public array $decisions = [],
    ) {}
}
