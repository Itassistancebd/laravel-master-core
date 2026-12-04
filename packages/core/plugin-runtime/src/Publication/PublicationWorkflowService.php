<?php

namespace MasterCore\PluginRuntime\Publication;

use Illuminate\Contracts\Auth\Authenticatable;
use MasterCore\PluginRuntime\Contracts\PublicationAuthorizer;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PublicationConflictException;
use MasterCore\PluginRuntime\Exceptions\PublicationPackageUnavailableException;
use MasterCore\PluginRuntime\Publication\PublicationSubmission;

final readonly class PublicationWorkflowService
{
    public function __construct(
        private PublicationRepository $repository,
        private PublicationAuthorizer $authorizer,
        private PublicationPackageFactsFactory $factsFactory,
    ) {}

    public function submit(PluginDescriptor $descriptor, string $requestId, Authenticatable $principal): PublicationSubmission
    {
        $actor = PublicationActor::fromPrincipal($principal);
        $this->authorizer->authorize($principal, PublicationAction::Submitted);
        $facts = $this->factsFactory->capture($descriptor);

        return $this->repository->createSubmission($facts, $requestId, $actor);
    }

    public function transition(
        string $submissionId,
        string $requestId,
        int $expectedRowVersion,
        PublicationAction $action,
        Authenticatable $principal,
        ?PublicationReasonCode $reason = null,
        ?PluginDescriptor $currentDescriptor = null,
    ): PublicationSubmission {
        $actor = PublicationActor::fromPrincipal($principal);
        $this->authorizer->authorize($principal, $action);
        $expectedPackage = null;

        if ($action === PublicationAction::Approved) {
            if ($currentDescriptor === null) {
                throw PublicationConflictException::conflict();
            }
            $expectedPackage = $this->factsFactory->capture($currentDescriptor);
            if ($expectedPackage->signatureStatus !== 'valid'
                || $expectedPackage->publisherTrustStatus !== 'trusted'
                || $expectedPackage->compatibilityStatus !== 'compatible'
                || $expectedPackage->dependencyStatus !== 'satisfied') {
                throw PublicationConflictException::conflict();
            }

            $stored = $this->repository->findExact($expectedPackage);
            if ($stored === null || $stored->id !== $submissionId) {
                throw PublicationConflictException::conflict();
            }
        }

        if (in_array($action, [PublicationAction::Rejected, PublicationAction::Revoked], true) && $reason === null) {
            throw PublicationConflictException::conflict();
        }

        return $this->repository->transition(
            $submissionId,
            $requestId,
            $expectedRowVersion,
            $action,
            $actor,
            $reason,
            $expectedPackage,
        );
    }
}
