<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardCaseStatus;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class GiftCardCaseService
{
    public function __construct(
        private GiftCardOperationsRepository $repository,
        private AuditLogServiceInterface $audit,
        private TenantAdminServiceInterface $tenantAdmins,
    ) {}

    public function detect(
        int $tenantId,
        GiftCardCaseKind $kind,
        GiftCardCaseSeverity $severity,
        array $finding,
        ?GiftCardReconciliationRun $run = null,
    ): GiftCardCase {
        return DB::transaction(function () use ($tenantId, $kind, $severity, $finding, $run): GiftCardCase {
            $now = now();
            $evidence = $finding['evidence'];
            $fingerprint = hash('sha256', $finding['rule'].'|'.$finding['subject']);
            $query = $this->repository->cases($tenantId);
            $case = $query->firstOrCreate([
                'tenant_id' => $tenantId,
                'kind' => $kind->value,
                'fingerprint' => $fingerprint,
            ], [
                'public_id' => (string) Str::uuid(),
                'rule' => $finding['rule'],
                'severity' => $severity->value,
                'evidence' => $evidence,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
            $created = $case->wasRecentlyCreated;
            $case = $this->repository->cases($tenantId)->lockForUpdate()->findOrFail($case->id);
            $previousEvidence = $case->evidence ?? [];
            $sameSignalEvent = isset($previousEvidence['event_id'], $evidence['event_id'])
                ? $previousEvidence['event_id'] === $evidence['event_id'] : $previousEvidence === $evidence;
            $sameSignal = $kind === GiftCardCaseKind::SECURITY && $sameSignalEvent
                && $case->severity->value >= $severity->value;
            if (! $created && $sameSignal) {
                return $case;
            }

            $case->fill([
                'card_public_id' => $evidence['card_public_id'] ?? null,
                'order_id' => $evidence['order_id'] ?? null,
                'refund_id' => $evidence['refund_id'] ?? null,
                'currency_id' => $evidence['currency_id'] ?? null,
                'expected_amount' => $finding['expected'] ?? null,
                'actual_amount' => $finding['actual'] ?? null,
                'evidence' => $evidence,
                'last_seen_at' => $now,
            ]);
            if ($run !== null) {
                $case->last_run_id = $run->id;
            }
            $upgrade = $severity->value > $case->severity->value;
            if ($upgrade) {
                $case->severity = $severity;
            }
            $reopened = ! $created && $case->status->isClosed() && (
                $case->status === GiftCardCaseStatus::RESOLVED || $kind === GiftCardCaseKind::SECURITY
                || $case->isDirty(['evidence', 'expected_amount', 'actual_amount'])
            );
            if ($reopened) {
                $case->forceFill([
                    'status' => GiftCardCaseStatus::OPEN,
                    'resolved_at' => null,
                    'escalated_at' => null,
                ]);
            }
            if ($created || $reopened || $upgrade) {
                $case->notification_due_at = $now;
                $case->notification_sequence++;
            }
            if ($case->verified_at !== null && ! $case->status->isClosed()) {
                $case->verified_at = null;
            }
            if (! $created && $case->isDirty(['evidence', 'severity', 'status', 'verified_at', 'expected_amount', 'actual_amount'])) {
                $case->version++;
            }
            $case->save();
            if ($created || $reopened) {
                $this->appendEvent($case, $created ? 'detected' : 'reopened', null, null);
            }

            return $case;
        }, 3);
    }

    public function lookup(?int $tenantId, GiftCardCaseKind $kind, string $publicId, bool $lock = false): GiftCardCase
    {
        return $this->repository->cases($tenantId)->where('kind', $kind->value)
            ->where('public_id', $publicId)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function transition(
        ?int $tenantId,
        GiftCardCaseKind $kind,
        string $publicId,
        string $action,
        Model $actor,
        array $input,
    ): GiftCardCase {
        return DB::transaction(function () use ($tenantId, $kind, $publicId, $action, $actor, $input): GiftCardCase {
            if (in_array($action, ['hold', 'release'], true)) {
                abort_unless($kind === GiftCardCaseKind::SECURITY && $tenantId !== null, 404);
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            }
            $case = $this->lookup($tenantId, $kind, $publicId, true);
            abort_unless($case->version === (int) $input['version'] && ! $case->status->isClosed(), 409, __('giftcard::operations.case_conflict'));
            $reason = $input['reason'] ?? null;
            match ($action) {
                'assign' => $this->assign($case, $actor, (int) ($input['assignee_id'] ?? $actor->getKey())),
                'acknowledge' => $this->advance($case, GiftCardCaseStatus::ACKNOWLEDGED, [GiftCardCaseStatus::OPEN]),
                'investigate' => $this->advance($case, GiftCardCaseStatus::INVESTIGATING, [GiftCardCaseStatus::OPEN, GiftCardCaseStatus::ACKNOWLEDGED]),
                'recheck' => $this->advance($case, GiftCardCaseStatus::INVESTIGATING, [GiftCardCaseStatus::OPEN, GiftCardCaseStatus::ACKNOWLEDGED, GiftCardCaseStatus::INVESTIGATING]),
                'verify' => $this->verify($case),
                'resolve' => $this->resolve($case),
                'hold', 'release' => $this->changeCardHold($case, $action, $actor, (string) $reason),
                'dismiss' => $case->forceFill(['status' => GiftCardCaseStatus::DISMISSED, 'resolved_at' => now(), 'notification_due_at' => null]),
                default => abort(404),
            };
            $case->version++;
            $case->save();
            $this->appendEvent($case, $action, $actor, $reason, $action === 'assign'
                ? ['assignee_id' => $case->assignee_id, 'assignee_type' => $case->assignee_type] : []);
            $this->audit->record('gift_card_case.'.$action, $case, [
                'tenant_id' => (int) $case->tenant_id,
                'case_public_id' => $publicId,
                'rule' => $case->rule,
                'status' => $case->status->key(),
            ], $actor);

            return $case;
        }, 3);
    }

    private function changeCardHold(GiftCardCase $case, string $action, Model $actor, string $reason): void
    {
        abort_unless($actor instanceof TenantAdmin && is_string($case->card_public_id), 404);
        abort_unless($case->status === GiftCardCaseStatus::INVESTIGATING, 409, __('giftcard::operations.case_conflict'));
        $tenantId = (int) $case->tenant_id;
        $cards = app(GiftCardServiceInterface::class);
        if ($action === 'hold') {
            $cards->suspend($tenantId, $case->card_public_id, $actor, $reason);
        } else {
            $cards->resume($tenantId, $case->card_public_id, $actor, $reason);
        }
    }

    private function assign(GiftCardCase $case, Model $actor, int $assigneeId): void
    {
        $admin = $actor instanceof Admin;
        $permission = $case->kind === GiftCardCaseKind::SECURITY ? 'gift-cards.security.manage' : 'gift-cards.reconciliation.manage';
        if ($admin) {
            $assignee = Admin::query()->whereKey($assigneeId)->firstOrFail();
            abort_unless($assignee->hasPermission($permission), 404);
        } else {
            abort_unless($this->tenantAdmins->notificationRecipients((int) $case->tenant_id, $permission)
                ->contains(fn (Model $candidate): bool => (int) $candidate->getKey() === $assigneeId), 404);
        }
        $case->forceFill([
            'assignee_id' => $assigneeId,
            'assignee_type' => $admin ? 'admin' : 'tenant_admin',
        ]);
    }

    private function advance(GiftCardCase $case, GiftCardCaseStatus $status, array $from): void
    {
        abort_unless(in_array($case->status, $from, true), 409, __('giftcard::operations.case_conflict'));
        $case->status = $status;
    }

    private function verify(GiftCardCase $case): void
    {
        abort_unless($case->kind === GiftCardCaseKind::RECONCILIATION, 409, __('giftcard::operations.case_conflict'));
        $lastClean = $this->repository->runs((int) $case->tenant_id)->where('status', GiftCardWorkStatus::SUCCEEDED->value)
            ->where('as_of', '>=', $case->last_seen_at)
            ->where('id', '>', $case->last_run_id)
            ->latest('as_of')->first();
        abort_unless($lastClean && ! $this->repository->source('gift_card_reconciliation_findings', (int) $case->tenant_id)
            ->where('run_id', $lastClean->id)->where('case_id', $case->id)->exists(), 409, __('giftcard::operations.recheck_required'));
        $case->verified_at = now();
    }

    private function resolve(GiftCardCase $case): void
    {
        if ($case->kind === GiftCardCaseKind::RECONCILIATION) {
            $this->verify($case);
        } else {
            abort_unless($case->status === GiftCardCaseStatus::INVESTIGATING, 409, __('giftcard::operations.case_conflict'));
        }
        $case->forceFill(['status' => GiftCardCaseStatus::RESOLVED, 'resolved_at' => now(), 'notification_due_at' => null]);
    }

    public function appendEvent(GiftCardCase $case, string $action, ?Model $actor, ?string $reason, array $details = []): void
    {
        DB::table('gift_card_case_events')->insert([
            'tenant_id' => $case->tenant_id,
            'case_id' => $case->id,
            'action' => $action,
            'actor_id' => $actor?->getKey(),
            'actor_type' => $actor === null ? null : ($actor instanceof Admin ? 'admin' : 'tenant_admin'),
            'reason' => $reason,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
