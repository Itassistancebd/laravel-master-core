<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Publication\PublicationAction;
use MasterCore\PluginRuntime\Publication\PublicationActor;
use MasterCore\PluginRuntime\Publication\PublicationPackageFacts;
use MasterCore\PluginRuntime\Publication\PublicationReasonCode;
use MasterCore\PluginRuntime\Publication\PublicationStatus;
use MasterCore\PluginRuntime\Publication\PublicationSubmission;

interface PublicationRepository
{
    /** @return array{submissions:list<PublicationSubmission>,total:int} */
    public function list(?PublicationStatus $status, ?string $pluginId, int $page, int $perPage): array;

    public function createSubmission(PublicationPackageFacts $package, string $requestId, PublicationActor $actor): PublicationSubmission;

    public function transition(
        string $submissionId,
        string $requestId,
        int $expectedRowVersion,
        PublicationAction $action,
        PublicationActor $actor,
        ?PublicationReasonCode $reason,
        ?PublicationPackageFacts $expectedPackage = null,
    ): PublicationSubmission;

    public function findById(string $submissionId): ?PublicationSubmission;

    public function findExact(PublicationPackageFacts $package): ?PublicationSubmission;

    /** Find the exact currently approved binding and manifest digest, component by component. */
    public function findApproved(PublicationPackageFacts $package): ?PublicationSubmission;
}
