<?php

declare(strict_types=1);

namespace Modules\Commission\App\Actions;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Events\CommissionAdjustmentCreated;
use Modules\Commission\App\Exceptions\InvalidTenantRelationshipException;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceReadInterface;

/**
 * Records a manual/system commission adjustment with full validation.
 *
 * Invariants (prompt.md US6):
 *   - amount != 0
 *   - reason mandatory for correction/goodwill/manual
 *   - vendor↔tenant approval check
 *   - currency validation (and currency match when linked to a commission)
 *   - actor morph from the authenticated principal
 *   - transactional, event after commit
 */
final class CreateCommissionAdjustmentAction
{
    public function __construct(
        private readonly CommissionAdjustmentRepository $adjustmentRepository,
    ) {}

    public function execute(CommissionAdjustmentData $data): CommissionAdjustment
    {
        return DB::transaction(function () use ($data): CommissionAdjustment {
            $linkedCommission = $this->validate($data);
            $adjustment = new CommissionAdjustment;
            $adjustment->tenant_id = $data->tenantId;
            $adjustment->vendor_id = $data->vendorId;
            $adjustment->order_id = $linkedCommission?->order_id ?? $data->orderId;
            $adjustment->order_item_id = $linkedCommission?->order_item_id ?? $data->orderItemId;
            $adjustment->refund_id = $data->refundId;
            $adjustment->order_item_commission_id = $data->orderItemCommissionId;
            $adjustment->type = $data->type->value;
            $adjustment->currency_id = $data->currencyId;
            $adjustment->amount = CommissionMath::normalizeScale($data->amount);
            $adjustment->reason = $data->reason;
            $adjustment->actor_id = $data->actorId;
            $adjustment->actor_type = $data->actorType;
            $adjustment->metadata = $data->metadata;
            $adjustment->save();

            CommissionAdjustmentCreated::dispatch(
                $adjustment->id,
                $data->tenantId,
                $data->vendorId,
                $data->currencyId,
                $adjustment->amount,
            );

            return $adjustment;
        });
    }

    private function validate(CommissionAdjustmentData $data): ?OrderItemCommission
    {
        $contextId = app(TenantContextInterface::class)->id();
        abort_unless($data->tenantId > 0 && ($contextId === null || $contextId === $data->tenantId), 404);
        if (in_array($data->type->value, CommissionAdjustmentType::systemOnly(), true)) {
            throw InvalidTenantRelationshipException::for('adjustment_type', 0);
        }
        // amount != 0
        if (CommissionMath::cmp($data->amount, '0') === 0) {
            throw InvalidTenantRelationshipException::for('adjustment_amount', 0);
        }

        // reason mandatory for correction/goodwill/manual
        $requiresReason = in_array($data->type, [
            CommissionAdjustmentType::CORRECTION,
            CommissionAdjustmentType::GOODWILL,
            CommissionAdjustmentType::MANUAL,
        ], true);

        if ($requiresReason && (empty($data->reason) || trim((string) $data->reason) === '')) {
            throw InvalidTenantRelationshipException::for('adjustment_reason', 0);
        }

        // vendor↔tenant approval check
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $data->tenantId)
            ->where('vendor_id', $data->vendorId)
            ->where('status', 2) // APPROVED
            ->exists();

        if (! $approved) {
            throw InvalidTenantRelationshipException::for('vendor', $data->vendorId);
        }

        if ($data->orderId !== null || $data->orderItemId !== null) {
            abort_unless(app(CommissionAdjustmentReferenceReadInterface::class)->matches(
                $data->tenantId, $data->vendorId, $data->currencyId, $data->orderId, $data->orderItemId), 404);
        }
        if ($data->orderItemCommissionId === null) {
            return null;
        }

        $commission = OrderItemCommission::query()
            ->where('id', $data->orderItemCommissionId)
            ->where('tenant_id', $data->tenantId)
            ->where('vendor_id', $data->vendorId)
            ->where('currency_id', $data->currencyId)
            ->first();

        abort_if($commission === null, 404);

        if ($data->orderId !== null && (int) $commission->order_id !== $data->orderId) {
            throw InvalidTenantRelationshipException::for('order', $data->orderId);
        }

        if ($data->orderItemId !== null && (int) $commission->order_item_id !== $data->orderItemId) {
            throw InvalidTenantRelationshipException::for('order_item', $data->orderItemId);
        }

        return $commission;
    }
}
