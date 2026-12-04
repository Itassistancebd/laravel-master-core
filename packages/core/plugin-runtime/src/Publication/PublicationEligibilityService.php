<?php

namespace MasterCore\PluginRuntime\Publication;

use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PublicationUnavailableException;
use Throwable;

/** Evaluates the publication-specific gate only; callers must still enforce every other install gate. */
final readonly class PublicationEligibilityService
{
    public function __construct(
        private PublicationRepository $repository,
        private PublicationPackageFactsFactory $factsFactory,
    ) {}

    public function evaluate(PluginDescriptor $descriptor): PublicationEligibilityResult
    {
        try {
            $facts = $this->factsFactory->capture($descriptor);
            if ($facts->signatureStatus !== 'valid') {
                return PublicationEligibilityResult::blocked('signature_invalid');
            }
            if ($facts->publisherTrustStatus !== 'trusted') {
                return PublicationEligibilityResult::blocked('publisher_trust_unavailable');
            }
            if ($facts->compatibilityStatus !== 'compatible') {
                return PublicationEligibilityResult::blocked('compatibility_blocked');
            }
            if ($facts->dependencyStatus !== 'satisfied') {
                return PublicationEligibilityResult::blocked('dependency_blocked');
            }

            return $this->repository->findApproved($facts) === null
                ? PublicationEligibilityResult::blocked('publication_not_approved')
                : PublicationEligibilityResult::eligible();
        } catch (PublicationUnavailableException) {
            return PublicationEligibilityResult::unavailable();
        } catch (Throwable) {
            return PublicationEligibilityResult::unavailable();
        }
    }
}
