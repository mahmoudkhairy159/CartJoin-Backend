<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Events\ShipmentMilestoneRecorded;
use Modules\Shipping\App\Events\ShipmentStatusChanged;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

final class ShipmentLifecycleService
{
    public function manual(Shipment $shipment, ShipmentStatus $next): void
    {
        $current = $shipment->verified_status ?? $shipment->status;
        if ($next === $current) {
            return;
        }

        if (! in_array($next, $current->manualNext(), true)) {
            throw ValidationException::withMessages(['status' => __('shipping::app.fulfillment.errors.parcel_transition')]);
        }

        $this->persistStatus($shipment, ['status' => $next]);
    }

    public function assertTrackingEditable(Shipment $shipment, array $tracking): void
    {
        foreach (['carrier', 'tracking_number', 'tracking_url'] as $field) {
            if (isset($tracking[$field]) && $tracking[$field] !== $shipment->{$field}
                && ($shipment->verified_status?->isPhysical() || $shipment->status->isPhysical()
                    || (app()->bound(CarrierBookingEvidenceInterface::class) && app(CarrierBookingEvidenceInterface::class)
                        ->hasBooking((int) $shipment->tenant_id, (int) $shipment->id)))) {
                throw ValidationException::withMessages([$field => __('shipping::app.fulfillment.errors.tracking_frozen')]);
            }
        }
    }

    /**
     * Compare a new fact with accepted evidence under the shipment lock.
     * Historical scans may fill earlier milestones, even after delivery.
     */
    public function acceptsVerified(Shipment $shipment, ShipmentStatus $status, CarbonImmutable $at, bool $isTest): bool
    {
        $order = $shipment->order;
        $orderedAt = $order?->placed_at ?? $order?->created_at;
        if ($order?->status === OrderStatus::CANCELLED || $orderedAt === null || $at->lt($orderedAt) || $at->isFuture()) {
            return false;
        }

        $facts = ShipmentFulfillmentEvidence::query()->where('tenant_id', $shipment->tenant_id)
            ->where('order_id', $shipment->order_id)->where('shipment_id', $shipment->id)
            ->where('is_test', (int) $isTest)->where('status', '>=', ShipmentStatus::DISPATCHED->value)
            ->get(['status', 'occurred_at']);
        foreach ($facts as $fact) {
            if ($fact->status === $status) {
                continue;
            }
            if ($fact->occurred_at->lte($at) && $fact->status->canAdvanceTo($status)) {
                continue;
            }
            if ($at->lte($fact->occurred_at) && $status->canAdvanceTo($fact->status)) {
                continue;
            }

            return false;
        }

        return true;
    }

    public function applyVerified(Shipment $shipment, ShipmentStatus $status, CarbonImmutable $at): void
    {
        if (! $status->isPhysical()) {
            return;
        }

        $current = $shipment->verified_status;
        $changes = [];
        if ($current === null) {
            // A late scan may be the first new write on a parcel with retained historical evidence.
            $facts = ShipmentFulfillmentEvidence::query()->where('tenant_id', $shipment->tenant_id)
                ->where('shipment_id', $shipment->id)->where('order_id', $shipment->order_id)
                ->where('is_test', 0)->where('status', '>=', ShipmentStatus::DISPATCHED->value);
            $latest = (clone $facts)->orderByDesc('status')->orderBy('occurred_at')->orderBy('id')->first();
            $changes = ['status' => $latest->status, 'verified_status' => $latest->status,
                'verified_status_at' => $latest->occurred_at,
                'shipped_at' => (clone $facts)->where('status', ShipmentStatus::DISPATCHED->value)->min('occurred_at'),
                'delivered_at' => $facts->where('status', ShipmentStatus::DELIVERED->value)->min('occurred_at')];
        } elseif ($current->canAdvanceTo($status) || ($current === $status && $at->lt($shipment->verified_status_at))) {
            $changes = ['status' => $status, 'verified_status' => $status, 'verified_status_at' => $at];
        }
        if ($status === ShipmentStatus::DISPATCHED && ($shipment->shipped_at === null
            || $current === null || $at->lt($shipment->shipped_at))) {
            $changes['shipped_at'] = $at;
        }
        if ($status === ShipmentStatus::DELIVERED && ($shipment->delivered_at === null
            || $current === null || $at->lt($shipment->delivered_at))) {
            $changes['delivered_at'] = $at;
        }

        if ($changes === []) {
            return;
        }

        $firstDispatchAt = $shipment->shipped_at === null ? ($changes['shipped_at'] ?? null) : null;
        $this->persistStatus($shipment, $changes);
        if ($firstDispatchAt !== null && $shipment->status !== ShipmentStatus::DISPATCHED) {
            app(WebhookPublicationInterface::class)->record(new ShipmentMilestoneRecorded(
                $shipment, ShipmentStatus::DISPATCHED, CarbonImmutable::parse($firstDispatchAt),
            ));
        }
    }

    private function persistStatus(Shipment $shipment, array $changes): void
    {
        $from = $shipment->status;
        $shipment->forceFill($changes)->save();
        $to = $shipment->status;
        if ($from !== $to) {
            app(WebhookPublicationInterface::class)->publishAfterCommit(new ShipmentStatusChanged($shipment->fresh(), $from, $to));
        }
    }
}
