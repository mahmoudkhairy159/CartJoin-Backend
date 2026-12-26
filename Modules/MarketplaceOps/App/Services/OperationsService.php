<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\MarketplaceOps\App\Contracts\OperationsQueueRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\OperationsRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\OperationsServiceInterface;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceCaseEventKind;
use Modules\MarketplaceOps\App\Enums\ServiceCaseKind;
use Modules\MarketplaceOps\App\Enums\ServiceCaseResponseIntent;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;
use Modules\MarketplaceOps\App\Exceptions\OperationsException;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServicePolicy;
use Modules\Vendor\App\Enums\VendorDocumentType;

final class OperationsService implements OperationsServiceInterface
{
    public function __construct(private readonly OperationsRepositoryInterface $repository, private readonly OperationsQueueRepositoryInterface $queues) {}

    public function policies(OperationsContext $context): Collection
    {
        $this->readAccess($context);

        return $this->repository->policies($context->requiredTenantId());
    }

    public function currentPolicy(OperationsContext $context): array
    {
        $this->readAccess($context);
        $policy = $this->repository->latestPolicy($context->requiredTenantId());
        $acceptance = $policy && $context->vendorId !== null
            ? $this->repository->acceptance($context->requiredTenantId(), $context->vendorId, (int) $policy->id) : null;

        return ['policy' => $policy, 'acceptance' => $acceptance];
    }

    public function publishPolicy(OperationsContext $context, array $input): ServicePolicy
    {
        $this->requireActorType($context, [OperationsActorType::TENANT]);
        $data = $this->policyInput($input);
        $key = $this->key($input);
        $hash = $this->hash(['actor' => $context->actorId, 'policy' => $data]);

        return DB::transaction(function () use ($context, $data, $key, $hash): ServicePolicy {
            $tenantId = $context->requiredTenantId();
            $this->repository->lockTenant($tenantId);
            $existing = $this->repository->policyByRequest($tenantId, $key);
            if ($existing) {
                $this->samePayload($existing->payload_hash, $hash);

                return $existing;
            }
            $latest = $this->repository->latestPolicy($tenantId);

            return $this->repository->createPolicy([...$data, 'tenant_id' => $tenantId, 'version' => (int) ($latest?->version ?? 0) + 1,
                'idempotency_key' => $key, 'payload_hash' => $hash, 'policy_hash' => $this->hash($data), 'published_at' => now(), 'created_by' => $context->actorId]);
        }, 3);
    }

    public function acceptPolicy(OperationsContext $context, int $policyId, string $policyHash): PolicyAcceptance
    {
        $this->requireActorType($context, [OperationsActorType::VENDOR]);

        return DB::transaction(function () use ($context, $policyId, $policyHash): PolicyAcceptance {
            $tenantId = $context->requiredTenantId();
            $this->repository->lockTenant($tenantId);
            $this->repository->relationship($tenantId, $context->vendorId, true, true);
            $policy = $this->repository->findPolicy($tenantId, $policyId);
            $this->samePayload($policy->policy_hash, $policyHash);
            $existing = $this->repository->acceptance($tenantId, $context->vendorId, $policyId);
            if ($existing) {
                return $existing;
            }
            if ((int) $this->repository->latestPolicy($tenantId)?->id !== $policyId) {
                throw new OperationsException('policy_changed');
            }

            return $this->repository->createAcceptance(['tenant_id' => $tenantId, 'vendor_id' => $context->vendorId, 'policy_id' => $policyId,
                'policy_hash' => $policy->policy_hash, 'accepted_by' => $context->actorId, 'accepted_at' => now()]);
        }, 3);
    }

    public function reviewers(OperationsContext $context, ?int $caseId = null): Collection
    {
        $this->requireActorType($context, [OperationsActorType::TENANT, OperationsActorType::PLATFORM]);
        $tenantId = $caseId === null ? $context->requiredTenantId() : (int) $this->repository->findCase($context, $caseId)->tenant_id;

        return $this->repository->reviewers($tenantId);
    }

    public function listCases(OperationsContext $context, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $this->readAccess($context);

        return $this->repository->listCases($context, $filters, $perPage);
    }

    public function participants(OperationsContext $context, string $search = '', int $perPage = 25): LengthAwarePaginator
    {
        $this->requireActorType($context, [OperationsActorType::TENANT]);

        return $this->repository->participants($context->requiredTenantId(), $search, $perPage);
    }

    public function showCase(OperationsContext $context, int $id): ServiceCase
    {
        $this->readAccess($context);

        return $this->repository->findCase($context, $id);
    }

    public function caseEvents(OperationsContext $context, int $id, ?int $beforeId = null, int $perPage = 50): Collection
    {
        $this->readAccess($context);

        return $this->repository->caseEvents($context, $id, $beforeId, $perPage);
    }

    public function openCase(OperationsContext $context, array $input): ServiceCase
    {
        $this->requireActorType($context, [OperationsActorType::TENANT]);
        $key = $this->key($input);
        $kind = ServiceCaseKind::tryFrom((int) ($input['kind'] ?? 0)) ?? throw ValidationException::withMessages(['kind' => __('marketplaceops::app.errors.invalid_kind')]);
        $data = ['vendor_id' => (int) ($input['vendor_id'] ?? 0), 'kind' => $kind->value,
            'title' => $this->text($input['title'] ?? '', 'title', 5, 160), 'opening_message' => $this->text($input['message'] ?? '', 'message', 10, 4000),
            'source_id' => isset($input['source_id']) ? (int) $input['source_id'] : null, 'owner_id' => isset($input['owner_id']) ? (int) $input['owner_id'] : null,
            'due_at' => $this->date($input['due_at'] ?? null)];
        $hash = $this->hash(['actor' => $context->actorId, 'case' => $data]);

        return DB::transaction(function () use ($context, $key, $kind, $data, $hash): ServiceCase {
            $tenantId = $context->requiredTenantId();
            $existing = $this->repository->caseByRequest($tenantId, $data['vendor_id'], $key);
            if ($existing) {
                $this->samePayload($existing->request_hash, $hash);

                return $this->repository->findCase($context, (int) $existing->id);
            }
            $this->repository->relationship($tenantId, $data['vendor_id'], false, true);
            $existing = $this->repository->caseByRequest($tenantId, $data['vendor_id'], $key);
            if ($existing) {
                $this->samePayload($existing->request_hash, $hash);

                return $this->repository->findCase($context, (int) $existing->id);
            }
            $source = $this->source($tenantId, $data['vendor_id'], $kind, $data['source_id']);
            $reviewers = $this->repository->reviewers($tenantId);
            $owner = $data['owner_id'] === null
                ? ($reviewers->firstWhere('id', $context->actorId) ?? $reviewers->first()) : $reviewers->firstWhere('id', $data['owner_id']);
            if (! $owner) {
                if ($data['owner_id'] !== null) {
                    throw new ModelNotFoundException;
                }
                throw ValidationException::withMessages(['owner_id' => __('marketplaceops::app.errors.reviewer_required')]);
            }
            $case = $this->repository->createCase(['tenant_id' => $tenantId, 'vendor_id' => $data['vendor_id'], 'owner_id' => $owner->id,
                'kind' => $kind->value, 'title' => $data['title'], 'opening_message' => $data['opening_message'], 'due_at' => $data['due_at'],
                ...$source, 'idempotency_key' => $key, 'request_hash' => $hash, 'created_by' => $context->actorId]);
            $this->append($context, $case, ServiceCaseEventKind::OPENED, null, $case->status, $key, $hash, $data['opening_message'], ['owner_id' => ['from' => null, 'to' => $owner->id], 'due_at' => ['from' => null, 'to' => $data['due_at']]]);

            $result = $this->repository->findCase($context, (int) $case->id);
            $result->wasRecentlyCreated = true;

            return $result;
        }, 3);
    }

    public function respond(OperationsContext $context, int $id, array $input): ServiceCase
    {
        $this->requireActorType($context, [OperationsActorType::VENDOR]);
        $intent = ServiceCaseResponseIntent::tryFrom((int) ($input['intent'] ?? ServiceCaseResponseIntent::REPLY->value));
        if ($intent === null) {
            throw ValidationException::withMessages(['intent' => __('marketplaceops::app.errors.invalid_intent')]);
        }
        $appeal = $intent === ServiceCaseResponseIntent::APPEAL;

        return $this->mutate($context, $id, $input, $appeal ? ServiceCaseEventKind::APPEAL : ServiceCaseEventKind::RESPONSE,
            function (ServiceCase $case) use ($context, $appeal): array {
                if ($appeal) {
                    $display = $this->repository->findCase($context, (int) $case->id);
                    if (! in_array($case->status, [ServiceCaseStatus::WARNING, ServiceCaseStatus::RESOLVED], true)
                        || (int) $display->latest_warning_id <= (int) $display->latest_appeal_id) {
                        throw new OperationsException('appeal_unavailable', 422);
                    }
                } elseif (! in_array($case->status, [ServiceCaseStatus::OPEN, ServiceCaseStatus::RESPONSE_RECEIVED, ServiceCaseStatus::WARNING], true)) {
                    throw new OperationsException('case_closed', 422);
                }

                return ['status' => ServiceCaseStatus::RESPONSE_RECEIVED->value];
            });
    }

    public function review(OperationsContext $context, int $id, array $input): ServiceCase
    {
        $this->requireActorType($context, [OperationsActorType::TENANT, OperationsActorType::PLATFORM]);
        $outcome = ServiceCaseStatus::tryFrom((int) ($input['outcome'] ?? 0));
        if (! in_array($outcome, [ServiceCaseStatus::WARNING, ServiceCaseStatus::RESOLVED, ServiceCaseStatus::DISMISSED], true)) {
            throw ValidationException::withMessages(['outcome' => __('marketplaceops::app.errors.invalid_outcome')]);
        }

        return $this->mutate($context, $id, $input, ServiceCaseEventKind::REVIEW, function (ServiceCase $case) use ($outcome): array {
            if (! in_array($case->status, [ServiceCaseStatus::OPEN, ServiceCaseStatus::RESPONSE_RECEIVED, ServiceCaseStatus::WARNING], true)) {
                throw new OperationsException('case_closed', 422);
            }

            return ['status' => $outcome->value];
        });
    }

    public function assign(OperationsContext $context, int $id, array $input): ServiceCase
    {
        $this->requireActorType($context, [OperationsActorType::TENANT, OperationsActorType::PLATFORM]);

        return $this->mutate($context, $id, $input, ServiceCaseEventKind::ASSIGNMENT, function (ServiceCase $case) use ($input): array {
            if (! in_array($case->status, [ServiceCaseStatus::OPEN, ServiceCaseStatus::RESPONSE_RECEIVED, ServiceCaseStatus::WARNING], true)) {
                throw new OperationsException('case_closed', 422);
            }
            $ownerId = (int) ($input['owner_id'] ?? 0);
            if (! $this->repository->reviewers((int) $case->tenant_id)->contains('id', $ownerId)) {
                throw new ModelNotFoundException;
            }
            $changes = ['owner_id' => $ownerId];
            if (array_key_exists('due_at', $input)) {
                $changes['due_at'] = $this->date($input['due_at']);
            }
            if ($this->changeSet($case, $changes) === []) {
                throw new OperationsException('no_change', 422);
            }

            return $changes;
        });
    }

    public function summary(OperationsContext $context): array
    {
        $this->readAccess($context);

        return ['cases' => $this->repository->caseCounts($context), 'pending_order_projections' => $this->queues->pendingProjectionCount($context), 'generated_at' => now()->toIso8601String()];
    }

    public function queue(OperationsContext $context, string $key, int $perPage = 15): LengthAwarePaginator
    {
        $this->readAccess($context);

        return $this->queues->queue($context, $key, $perPage);
    }

    private function mutate(OperationsContext $context, int $id, array $input, ServiceCaseEventKind $kind, callable $change): ServiceCase
    {
        $key = $this->key($input);
        $note = $this->text($input['message'] ?? '', 'message', 10, 4000);
        $command = ['expected_revision' => (int) ($input['expected_revision'] ?? 0), 'message' => $note];
        if ($kind === ServiceCaseEventKind::REVIEW) {
            $command['outcome'] = (int) ($input['outcome'] ?? 0);
        } elseif ($kind === ServiceCaseEventKind::ASSIGNMENT) {
            $command['owner_id'] = (int) ($input['owner_id'] ?? 0);
            if (array_key_exists('due_at', $input)) {
                $command['due_at'] = $this->date($input['due_at']);
            }
        }
        $hash = $this->hash(['actor_type' => $context->actorType->value, 'actor_id' => $context->actorId, 'operation' => $kind->value, 'input' => $command]);

        return DB::transaction(function () use ($context, $id, $input, $kind, $change, $key, $note, $hash): ServiceCase {
            if ($context->actorType === OperationsActorType::VENDOR) {
                $this->repository->relationship($context->requiredTenantId(), $context->vendorId, true, true);
            }
            $case = $this->repository->lockCase($context, $id);
            $event = $this->repository->eventByRequest($case, $key);
            if ($event) {
                $this->samePayload($event->payload_hash, $hash);

                return $this->repository->findCase($context, $id);
            }
            if ((int) ($input['expected_revision'] ?? 0) !== (int) $case->revision) {
                throw new OperationsException('revision_conflict');
            }
            $data = $change($case);
            $before = $case->status;
            $changes = $this->changeSet($case, $data);
            $this->repository->updateCase($case, [...$data, 'revision' => (int) $case->revision + 1]);
            $this->append($context, $case, $kind, $before, $case->status, $key, $hash, $note, $changes);

            return $this->repository->findCase($context, $id);
        }, 3);
    }

    private function append(OperationsContext $context, ServiceCase $case, ServiceCaseEventKind $kind, ?ServiceCaseStatus $from, ServiceCaseStatus $to, string $key, string $hash, string $note, array $changes): void
    {
        $this->repository->appendEvent(['tenant_id' => $case->tenant_id, 'vendor_id' => $case->vendor_id, 'case_id' => $case->id,
            'event_kind' => $kind->value, 'actor_type' => $context->actorType->value, 'actor_id' => $context->actorId,
            'from_status' => $from?->value, 'to_status' => $to->value, 'result_revision' => $case->revision,
            'idempotency_key' => $key, 'payload_hash' => $hash, 'note' => $note, 'changes' => $changes, 'occurred_at' => now()]);
    }

    private function source(int $tenantId, int $vendorId, ServiceCaseKind $kind, ?int $sourceId): array
    {
        if ($kind === ServiceCaseKind::GENERAL) {
            if ($sourceId !== null) {
                throw ValidationException::withMessages(['source_id' => __('marketplaceops::app.errors.general_source')]);
            }

            return [];
        }
        if (! $sourceId || $sourceId < 1) {
            throw ValidationException::withMessages(['source_id' => __('marketplaceops::app.errors.source_required')]);
        }
        if ($kind === ServiceCaseKind::DOCUMENT) {
            $source = $this->repository->sourceDocument($vendorId, $sourceId);

            return ['document_id' => $source->id, 'source_reference' => 'DOC-'.$source->id];
        }
        $order = $this->repository->sourceOrder($tenantId, $vendorId, $sourceId);
        if ($kind === ServiceCaseKind::CANCELLATION && $order->status !== 'cancelled') {
            throw ValidationException::withMessages(['source_id' => __('marketplaceops::app.errors.not_cancelled')]);
        }
        if ($kind === ServiceCaseKind::LATE_DISPATCH) {
            if (in_array($order->status, ['cancelled', 'refunded', 'refund_requested'], true)
                || ! $this->repository->lateDispatchTarget($tenantId, $vendorId, $sourceId)) {
                throw ValidationException::withMessages(['source_id' => __('marketplaceops::app.errors.target_required')]);
            }
        }

        return ['order_id' => $order->id, 'source_reference' => $order->order_number];
    }

    private function policyInput(array $input): array
    {
        $data = [];
        foreach (['en', 'ar'] as $locale) {
            $data[$locale] = ['title' => $this->text($input[$locale]['title'] ?? '', $locale.'.title', 5, 120), 'body' => $this->text($input[$locale]['body'] ?? '', $locale.'.body', 20, 12000)];
        }
        $hours = $input['dispatch_hours'] ?? null;
        if ($hours !== null && (filter_var($hours, FILTER_VALIDATE_INT) === false || (int) $hours < 1 || (int) $hours > 8760)) {
            throw ValidationException::withMessages(['dispatch_hours' => __('marketplaceops::app.errors.invalid_clock')]);
        }
        $data['dispatch_hours'] = $hours === null ? null : (int) $hours;
        foreach (['required_document_types', 'required_expiry_types'] as $field) {
            $values = $input[$field] ?? [];
            if (! is_array($values) || count($values) > 5 || array_filter($values, fn ($v) => filter_var($v, FILTER_VALIDATE_INT) === false || ! in_array((int) $v, VendorDocumentType::getValues(), true))) {
                throw ValidationException::withMessages([$field => __('marketplaceops::app.errors.invalid_document_types')]);
            }
            $values = array_values(array_unique(array_map('intval', $values)));
            sort($values);
            $data[$field] = $values;
        }
        if (array_diff($data['required_expiry_types'], $data['required_document_types']) !== []) {
            throw ValidationException::withMessages(['required_expiry_types' => __('marketplaceops::app.errors.expiry_subset')]);
        }

        return $data;
    }

    private function readAccess(OperationsContext $context): void
    {
        $this->repository->assertActor($context);
        if ($context->actorType === OperationsActorType::VENDOR) {
            $this->repository->relationship($context->requiredTenantId(), $context->vendorId, true);
        }
    }

    private function requireActorType(OperationsContext $context, array $allowed): void
    {
        if (! in_array($context->actorType, $allowed, true)) {
            throw new OperationsException('scope_forbidden', 403);
        }
        $this->repository->assertActor($context);
    }

    private function changeSet(ServiceCase $case, array $data): array
    {
        $changes = [];
        foreach ($data as $field => $after) {
            $before = $case->getAttribute($field);
            if ($before instanceof \BackedEnum) {
                $before = $before->value;
            } elseif ($before instanceof \DateTimeInterface) {
                $before = CarbonImmutable::instance($before)->utc()->toDateTimeString();
            }
            if ($before !== $after) {
                $changes[$field] = ['from' => $before, 'to' => $after];
            }
        }

        return $changes;
    }

    private function key(array $input): string
    {
        $key = $input['idempotency_key'] ?? '';
        if (! is_string($key) || strlen($key) !== 36 || ! Str::isUuid($key)) {
            throw ValidationException::withMessages(['idempotency_key' => __('marketplaceops::app.errors.request_key')]);
        }

        return strtolower($key);
    }

    private function text(mixed $value, string $field, int $min, int $max): string
    {
        if (! is_string($value) || mb_strlen(trim($value)) < $min || mb_strlen(trim($value)) > $max) {
            throw ValidationException::withMessages([$field => __('marketplaceops::app.errors.invalid_text')]);
        }

        return str_replace("\r\n", "\n", trim($value));
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc()->toDateTimeString();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['due_at' => __('marketplaceops::app.errors.invalid_date')]);
        }
    }

    private function hash(array $data): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = $canonical($item);
                }
            }

            return $value;
        };

        return hash('sha256', json_encode($canonical($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function samePayload(string $expected, string $actual): void
    {
        if (! hash_equals($expected, $actual)) {
            throw new OperationsException('idempotency_conflict');
        }
    }
}
