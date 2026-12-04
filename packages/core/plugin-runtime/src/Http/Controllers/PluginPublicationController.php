<?php

namespace MasterCore\PluginRuntime\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Exceptions\PluginCatalogUnavailableException;
use MasterCore\PluginRuntime\Exceptions\PublicationConflictException;
use MasterCore\PluginRuntime\Exceptions\PublicationPackageUnavailableException;
use MasterCore\PluginRuntime\Exceptions\PublicationUnavailableException;
use MasterCore\PluginRuntime\Http\RequestFieldGuard;
use MasterCore\PluginRuntime\Publication\PublicationAction;
use MasterCore\PluginRuntime\Publication\PublicationReasonCode;
use MasterCore\PluginRuntime\Publication\PublicationStatus;
use MasterCore\PluginRuntime\Publication\PublicationSubmission;
use MasterCore\PluginRuntime\Publication\PublicationWorkflowService;
use Throwable;

final class PluginPublicationController
{
    public function index(Request $request, PublicationRepository $repository): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), ['status', 'plugin_id', 'page', 'per_page'])) {
            throw ValidationException::withMessages(['request' => ['Unsupported fields were supplied.']]);
        }

        $values = Validator::make($request->query(), [
            'status' => ['sometimes', 'string', Rule::in(array_map(static fn (PublicationStatus $status): string => $status->value, PublicationStatus::cases()))],
            'plugin_id' => ['sometimes', 'string', 'max:128', 'regex:/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        try {
            $result = $repository->list(
                isset($values['status']) ? PublicationStatus::from($values['status']) : null,
                $values['plugin_id'] ?? null,
                (int) ($values['page'] ?? 1),
                (int) ($values['per_page'] ?? 20),
            );
            $page = (int) ($values['page'] ?? 1);
            $perPage = (int) ($values['per_page'] ?? 20);

            return response()->json([
                'success' => true,
                'data' => ['submissions' => array_map($this->present(...), $result['submissions'])],
                'meta' => [
                    'current_page' => $page,
                    'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
                    'per_page' => $perPage,
                    'total' => $result['total'],
                ],
            ])->header('Cache-Control', 'private, no-store');
        } catch (PublicationUnavailableException $exception) {
            return $this->unavailable($exception);
        } catch (PublicationConflictException $exception) {
            return $this->conflict($exception);
        }
    }

    public function show(Request $request, string $submissionId, PublicationRepository $repository): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), [])) {
            throw ValidationException::withMessages(['request' => ['Unsupported fields were supplied.']]);
        }

        try {
            $submission = $repository->findById($submissionId);

            return $submission === null
                ? response()->json(['success' => false, 'error' => ['code' => 'plugin_publication_not_found']], 404)->header('Cache-Control', 'private, no-store')
                : response()->json(['success' => true, 'data' => ['submission' => $this->present($submission)]])->header('Cache-Control', 'private, no-store');
        } catch (PublicationUnavailableException $exception) {
            return $this->unavailable($exception);
        }
    }

    public function submit(Request $request, PluginCatalog $catalog, PublicationWorkflowService $workflow): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), []) ||
            ! RequestFieldGuard::containsOnly($request->all(), ['plugin_id', 'request_id'])) {
            throw ValidationException::withMessages(['request' => ['Unsupported fields were supplied.']]);
        }

        $values = Validator::make($request->all(), [
            'plugin_id' => ['required', 'string', 'max:128', 'regex:/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D'],
            'request_id' => ['required', 'uuid'],
        ])->validate();

        try {
            $descriptor = $catalog->find($values['plugin_id']);
            if ($descriptor === null) {
                return response()->json(['success' => false, 'error' => ['code' => 'plugin_not_found']], 404)->header('Cache-Control', 'private, no-store');
            }
            $actor = $this->principal($request);
            $submission = $workflow->submit($descriptor, $values['request_id'], $actor);

            return response()->json(['success' => true, 'data' => ['submission' => $this->present($submission)]], 200)
                ->header('Cache-Control', 'private, no-store');
        } catch (PublicationConflictException $exception) {
            return $this->conflict($exception);
        } catch (PublicationPackageUnavailableException|PublicationUnavailableException|PluginCatalogUnavailableException $exception) {
            return $this->unavailable($exception);
        }
    }

    public function review(Request $request, string $submissionId, PublicationRepository $repository, PublicationWorkflowService $workflow): JsonResponse
    {
        return $this->transition($request, $submissionId, PublicationAction::ReviewStarted, $repository, $workflow);
    }

    public function approve(Request $request, string $submissionId, PublicationRepository $repository, PublicationWorkflowService $workflow, PluginCatalog $catalog): JsonResponse
    {
        return $this->transition($request, $submissionId, PublicationAction::Approved, $repository, $workflow, $catalog);
    }

    public function reject(Request $request, string $submissionId, PublicationRepository $repository, PublicationWorkflowService $workflow): JsonResponse
    {
        return $this->transition($request, $submissionId, PublicationAction::Rejected, $repository, $workflow);
    }

    public function revoke(Request $request, string $submissionId, PublicationRepository $repository, PublicationWorkflowService $workflow): JsonResponse
    {
        return $this->transition($request, $submissionId, PublicationAction::Revoked, $repository, $workflow);
    }

    private function transition(
        Request $request,
        string $submissionId,
        PublicationAction $action,
        PublicationRepository $repository,
        PublicationWorkflowService $workflow,
        ?PluginCatalog $catalog = null,
    ): JsonResponse {
        $allowedFields = ['request_id', 'expected_row_version'];
        if (in_array($action, [PublicationAction::Rejected, PublicationAction::Revoked], true)) {
            $allowedFields[] = 'reason_code';
        }
        if (! RequestFieldGuard::containsOnly($request->query(), []) ||
            ! RequestFieldGuard::containsOnly($request->all(), $allowedFields)) {
            throw ValidationException::withMessages(['request' => ['Unsupported fields were supplied.']]);
        }

        $values = Validator::make($request->all(), [
            'request_id' => ['required', 'uuid'],
            'expected_row_version' => ['required', 'integer', 'min:1'],
            'reason_code' => [Rule::requiredIf(in_array($action, [PublicationAction::Rejected, PublicationAction::Revoked], true)), 'nullable', 'string', Rule::in(array_map(static fn (PublicationReasonCode $reason): string => $reason->value, PublicationReasonCode::cases()))],
        ])->validate();

        try {
            $currentDescriptor = null;
            if ($action === PublicationAction::Approved) {
                $existing = $repository->findById($submissionId);
                if ($existing === null) {
                    return response()->json(['success' => false, 'error' => ['code' => 'plugin_publication_not_found']], 404)->header('Cache-Control', 'private, no-store');
                }
                $currentDescriptor = $catalog?->find($existing->package->binding->pluginId);
                if ($currentDescriptor === null) {
                    return response()->json(['success' => false, 'error' => ['code' => 'plugin_publication_package_unavailable']], 503)->header('Cache-Control', 'private, no-store');
                }
            }

            $submission = $workflow->transition(
                $submissionId,
                $values['request_id'],
                (int) $values['expected_row_version'],
                $action,
                $this->principal($request),
                isset($values['reason_code']) ? PublicationReasonCode::from($values['reason_code']) : null,
                $currentDescriptor,
            );

            return response()->json(['success' => true, 'data' => ['submission' => $this->present($submission)]])
                ->header('Cache-Control', 'private, no-store');
        } catch (PublicationConflictException $exception) {
            return $this->conflict($exception);
        } catch (PublicationPackageUnavailableException|PublicationUnavailableException|PluginCatalogUnavailableException $exception) {
            return $this->unavailable($exception);
        }
    }

    private function principal(Request $request): Authenticatable
    {
        $principal = $request->user();
        if (! $principal instanceof Authenticatable) {
            abort(401);
        }

        return $principal;
    }

    /** @return array<string, mixed> */
    private function present(PublicationSubmission $submission): array
    {
        $package = $submission->package;

        return [
            'id' => $submission->id,
            'request_id' => $submission->requestId,
            'plugin_id' => $package->binding->pluginId,
            'package_identity' => $package->binding->packageIdentity,
            'package_version' => $package->binding->packageVersion,
            'content_sha256' => $package->binding->contentSha256,
            'manifest_sha256' => $package->manifestSha256,
            'binding_sha256' => $package->binding->sha256,
            'publisher_id' => $package->binding->publisherId,
            'key_id' => $package->binding->keyId,
            'signature_status' => $package->signatureStatus,
            'publisher_trust_status' => $package->publisherTrustStatus,
            'compatibility_status' => $package->compatibilityStatus,
            'dependency_status' => $package->dependencyStatus,
            'manifest' => $package->manifestSnapshot,
            'dependencies' => $package->dependencySnapshot,
            'permissions' => $package->permissionSnapshot,
            'status' => $submission->status->value,
            'row_version' => $submission->rowVersion,
            'submitted_by' => ['type' => $submission->submitter->type, 'id' => $submission->submitter->id],
            'submitted_at' => $submission->submittedAt?->toIso8601String(),
            'review_started_at' => $submission->reviewStartedAt?->toIso8601String(),
            'created_at' => $submission->createdAt->toIso8601String(),
            'updated_at' => $submission->updatedAt->toIso8601String(),
            'decisions' => array_map(static fn ($decision): array => [
                'id' => $decision->id,
                'request_id' => $decision->requestId,
                'revision' => $decision->revision,
                'action' => $decision->action->value,
                'from_state' => $decision->fromState?->value,
                'to_state' => $decision->toState->value,
                'actor' => ['type' => $decision->actor->type, 'id' => $decision->actor->id],
                'reason_code' => $decision->reasonCode?->value,
                'created_at' => $decision->createdAt->toIso8601String(),
            ], $submission->decisions),
        ];
    }

    private function conflict(PublicationConflictException $exception): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => 'plugin_publication_conflict']], 409)
            ->header('Cache-Control', 'private, no-store');
    }

    private function unavailable(Throwable $exception): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => 'plugin_publication_unavailable']], 503)
            ->header('Cache-Control', 'private, no-store');
    }
}
