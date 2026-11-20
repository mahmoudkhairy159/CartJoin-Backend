<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardStaffServiceInterface;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardApprovalAction;
use Modules\GiftCard\App\Enums\GiftCardApprovalStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardStaffApproval;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Repositories\GiftCardStaffApprovalRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class GiftCardStaffService implements GiftCardStaffServiceInterface
{
    public function __construct(
        private GiftCardStaffApprovalRepository $approvals,
        private GiftCardRepositoryInterface $cards,
        private GiftCardServiceInterface $service,
        private GiftCardPolicyService $policies,
        private AuditLogServiceInterface $audit,
    ) {}

    public function issue(int $tenantId, array $data, TenantAdmin $actor): GiftCard|GiftCardStaffApproval
    {
        return DB::transaction(function () use ($tenantId, $data, $actor): GiftCard|GiftCardStaffApproval {
            $this->lockTenant($tenantId);
            $data['amount'] = bcadd((string) $data['amount'], '0', 2);
            $data['currency_id'] = (int) $data['currency_id'];
            $data['reason'] = GiftCardService::safeReason($data['reason']);
            $data['owner_user_id'] = isset($data['owner_user_id']) ? (int) $data['owner_user_id'] : null;
            ksort($data);
            $approval = $this->previous($tenantId, GiftCardApprovalAction::ISSUE, $data['idempotency_key']);
            if ($approval) {
                $this->assertReplay($approval, $data, $actor);

                return $approval;
            }

            $issued = $this->cards->queryForTenant($tenantId)->where('idempotency_key', $data['idempotency_key'])->exists();
            if ($issued || ! $this->requiresApproval($tenantId, GiftCardType::COMPENSATORY, $data['amount'])) {
                return $this->executeIssue($tenantId, $data, (int) $actor->id);
            }

            return $this->request($tenantId, GiftCardApprovalAction::ISSUE, $data, $actor);
        }, 3);
    }

    public function adjust(int $tenantId, string $publicId, array $data, TenantAdmin $actor): GiftCard|GiftCardStaffApproval
    {
        return DB::transaction(function () use ($tenantId, $publicId, $data, $actor): GiftCard|GiftCardStaffApproval {
            $this->lockTenant($tenantId);
            $card = $this->cards->findByPublicId($tenantId, $publicId, true) ?? abort(404);
            $data = [
                'card_public_id' => $publicId,
                'amount' => bcadd((string) $data['amount'], '0', 2),
                'reason' => GiftCardService::safeReason($data['reason']),
                'idempotency_key' => $data['idempotency_key'],
                'currency_id' => (int) $card->currency_id,
            ];
            $approval = $this->previous($tenantId, GiftCardApprovalAction::ADJUST, $data['idempotency_key']);
            if ($approval) {
                $this->assertReplay($approval, $data, $actor);

                return $approval;
            }

            $applied = GiftCardTransaction::query()->where('tenant_id', $tenantId)
                ->where('idempotency_key', 'adjust:'.$data['idempotency_key'])->exists();
            if ($applied || ! $this->requiresApproval($tenantId, $card->card_type, $data['amount'])) {
                return $this->service->adjust($tenantId, $publicId, $data['amount'], $data['reason'], $data['idempotency_key'], $actor);
            }

            return $this->request($tenantId, GiftCardApprovalAction::ADJUST, $data, $actor, $card);
        }, 3);
    }

    public function cancel(int $tenantId, string $publicId, string $reason, TenantAdmin $actor): GiftCard|GiftCardStaffApproval
    {
        return DB::transaction(function () use ($tenantId, $publicId, $reason, $actor): GiftCard|GiftCardStaffApproval {
            $this->lockTenant($tenantId);
            $card = $this->cards->findByPublicId($tenantId, $publicId, true) ?? abort(404);
            if ($card->lifecycle_status === GiftCardStatus::CANCELLED || ! $this->requiresApproval($tenantId, $card->card_type, (string) $card->current_balance)) {
                return $this->service->cancel($tenantId, $publicId, $actor, $reason);
            }
            $data = [
                'card_public_id' => $publicId,
                'amount' => (string) $card->current_balance,
                'reason' => GiftCardService::safeReason($reason),
                'idempotency_key' => 'cancel:'.$publicId.':'.$card->lock_version,
                'currency_id' => (int) $card->currency_id,
                'lock_version' => (int) $card->lock_version,
            ];
            $approval = $this->previous($tenantId, GiftCardApprovalAction::CANCEL, $data['idempotency_key']);
            if ($approval) {
                $this->assertReplay($approval, $data, $actor);

                return $approval;
            }

            return $this->request($tenantId, GiftCardApprovalAction::CANCEL, $data, $actor, $card);
        }, 3);
    }

    public function approvals(int $tenantId, int $actorId, bool $reviewer, int $perPage = 15): LengthAwarePaginator
    {
        return $this->approvals->queryForTenant($tenantId)->with([
            'giftCard' => fn ($card) => $card->where('tenant_id', $tenantId)->select(['id', 'public_id']),
        ])->when(! $reviewer, fn ($query) => $query->where('requested_by_id', $actorId))
            ->latest('id')->paginate(max(1, min(100, $perPage)));
    }

    public function review(int $tenantId, string $publicId, bool $approved, string $reason, TenantAdmin $reviewer): GiftCardStaffApproval
    {
        return DB::transaction(function () use ($tenantId, $publicId, $approved, $reason, $reviewer): GiftCardStaffApproval {
            $this->lockTenant($tenantId);
            $approval = $this->approvals->queryForTenant($tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $terminal = $approved ? GiftCardApprovalStatus::APPROVED : GiftCardApprovalStatus::REJECTED;
            $reason = GiftCardService::safeReason($reason);
            abort_if((int) $approval->requested_by_id === (int) $reviewer->id, 403, __('giftcard::staff.separate_reviewer'));
            if ($approval->status !== GiftCardApprovalStatus::PENDING) {
                abort_unless($approval->status === $terminal && (int) $approval->reviewed_by_id === (int) $reviewer->id
                    && $approval->review_reason === $reason, 409, __('giftcard::staff.approval_already_reviewed'));

                return $approval->load('giftCard:id,public_id');
            }

            if ($approved) {
                $data = $approval->payload;
                $card = match ($approval->action) {
                    GiftCardApprovalAction::ISSUE => $this->executeIssue($tenantId, $data, (int) $approval->requested_by_id),
                    GiftCardApprovalAction::ADJUST => $this->service->adjust($tenantId, $data['card_public_id'], $data['amount'],
                        $data['reason'], $data['idempotency_key'], $reviewer),
                    GiftCardApprovalAction::CANCEL => $this->cancelConfirmedCard($tenantId, $data, $reviewer),
                };
                $approval->gift_card_id = $card->id;
            }
            $approval->fill([
                'status' => $terminal, 'reviewed_by_id' => $reviewer->id,
                'review_reason' => $reason, 'reviewed_at' => now(), 'payload' => [],
            ])->save();
            $this->audit->record('gift_card.approval_'.$terminal->key(), $approval, [
                'public_id' => $approval->public_id, 'reason' => $reason,
                'action' => $approval->action->key(), 'amount' => $approval->amount,
            ], $reviewer);

            return $approval->load('giftCard:id,public_id');
        }, 3);
    }

    private function executeIssue(int $tenantId, array $data, int $actorId): GiftCard
    {
        return $this->service->issueCompensatory($tenantId, new IssueGiftCardData(
            (string) $data['amount'], (int) $data['currency_id'], $data['idempotency_key'], $data['reason'],
            recipientEmail: $data['recipient_email'] ?? null, recipientName: $data['recipient_name'] ?? null,
            giftMessage: $data['gift_message'] ?? null, ownerUserId: $data['owner_user_id'] ?? null, actorId: $actorId,
        ));
    }

    private function cancelConfirmedCard(int $tenantId, array $data, TenantAdmin $reviewer): GiftCard
    {
        $card = $this->cards->findByPublicId($tenantId, $data['card_public_id'], true) ?? abort(404);
        abort_unless((int) $card->lock_version === $data['lock_version'], 409, __('giftcard::staff.approval_stale'));

        return $this->service->cancel($tenantId, $data['card_public_id'], $reviewer, $data['reason']);
    }

    private function requiresApproval(int $tenantId, GiftCardType $type, string $amount): bool
    {
        $platformMaximum = (string) config('giftcard.approval_threshold', '500.00');
        $threshold = (string) ($this->policies->get($tenantId, $type)?->approval_threshold ?? $platformMaximum);
        $absoluteAmount = ltrim($amount, '-');

        return bccomp($absoluteAmount, $threshold, 2) >= 0 || bccomp($absoluteAmount, $platformMaximum, 2) >= 0;
    }

    private function previous(int $tenantId, GiftCardApprovalAction $action, string $key): ?GiftCardStaffApproval
    {
        return $this->approvals->queryForTenant($tenantId)->where('action', $action->value)
            ->where('idempotency_key', $key)->lockForUpdate()->first();
    }

    private function assertReplay(GiftCardStaffApproval $approval, array $payload, TenantAdmin $actor): void
    {
        abort_unless((int) $approval->requested_by_id === (int) $actor->id
            && hash_equals($approval->fingerprint, $this->fingerprint($payload)),
            409, __('giftcard::staff.approval_conflict'));
    }

    private function request(int $tenantId, GiftCardApprovalAction $action, array $data, TenantAdmin $actor, ?GiftCard $card = null): GiftCardStaffApproval
    {
        $approval = GiftCardStaffApproval::query()->create([
            'tenant_id' => $tenantId, 'public_id' => (string) Str::uuid(), 'gift_card_id' => $card?->id,
            'currency_id' => $data['currency_id'], 'requested_by_id' => $actor->id,
            'action' => $action, 'status' => GiftCardApprovalStatus::PENDING, 'amount' => $data['amount'],
            'reason' => $data['reason'], 'idempotency_key' => $data['idempotency_key'],
            'fingerprint' => $this->fingerprint($data), 'payload' => $data,
        ]);
        $approval->setRelation('giftCard', $card);
        $this->audit->record('gift_card.approval_requested', $approval, [
            'public_id' => $approval->public_id, 'reason' => $approval->reason,
            'action' => $action->key(), 'amount' => $approval->amount,
        ], $actor);

        return $approval;
    }

    private function fingerprint(array $payload): string
    {
        // Bind idempotency to the original recipient without keeping a public
        // digest that could be used to infer their email address.
        return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }
}
