<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderAmendmentShippingReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\Enums\PackingManifestState;

final readonly class OrderAmendmentShippingReadService implements OrderAmendmentShippingReadInterface
{
    public function __construct(
        private TenantContextInterface $context,
        private PackingManifestRepositoryInterface $packing,
        private CarrierBookingEvidenceInterface $bookings,
    ) {}

    public function hasSealedPackingOrActiveBooking(Order $order): bool
    {
        if ($this->context->id() !== (int) $order->tenant_id) {
            throw new ModelNotFoundException;
        }
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('An amendment must retain the order mutation locks.');
        }
        if ($this->packing->manifest($order, true)?->status === PackingManifestState::SEALED) {
            return true;
        }

        return $this->packing->parcels($order, true)->contains(fn ($parcel) =>
            $this->bookings->hasBooking((int) $order->tenant_id, (int) $parcel->id));
    }
}
