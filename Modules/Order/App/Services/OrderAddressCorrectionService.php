<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\OrderAddressCorrectionRepositoryInterface;
use Modules\Order\App\Contracts\OrderAddressCorrectionServiceInterface;
use Modules\Order\App\Contracts\OrderAddressShippingEligibilityInterface;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Models\OrderAddressCorrection;
use Modules\Order\App\Repositories\OrderAddressCorrectionRepository;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class OrderAddressCorrectionService implements OrderAddressCorrectionServiceInterface, EffectiveShippingAddressInterface
{
    public function __construct(
        private TenantContextInterface $tenant,
        private OrderRepositoryInterface $orders,
        private OrderAddressCorrectionRepositoryInterface $addresses,
        private OrderAmendmentGuardInterface $guard,
        private OrderAddressShippingEligibilityInterface $shipping,
    ) {}

    public function forOrder(int $tenantId, int $orderId): ?array
    {
        $this->assertTenant($tenantId);

        return $this->addresses->corrections($tenantId, $orderId)->latest('revision')->first()?->address
            ?? $this->addresses->original($tenantId, $orderId);
    }

    public function history(int $tenantId, int $orderId): array
    {
        $this->assertTenant($tenantId);
        return DB::transaction(function () use ($tenantId, $orderId): array {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $receipts = $this->addresses->corrections($tenantId, $orderId)->latest('revision')->limit(50)->get();
            $original = $this->addresses->original($tenantId, $orderId);
            $address = $receipts->first()?->address ?? $original;
            $editable = false;

            if ($original && $address && is_array($order->shipping_selection)) {
                try {
                    $this->guard->assertEditable($order);
                    $this->shipping->assertSameService($tenantId, $original, $address, $order->shipping_selection);
                    $editable = true;
                } catch (HttpExceptionInterface $error) {
                    if ($error->getStatusCode() !== 409) {
                        throw $error;
                    }
                }
            }

            return [
                'revision' => $receipts->first()?->revision ?? 0,
                'address' => $address,
                'editable' => $editable,
                'receipts' => $receipts,
            ];
        }, 3);
    }

    public function correct(int $tenantId, int $orderId, int $actorId, array $command): OrderAddressCorrection
    {
        $this->assertTenant($tenantId);
        $address = $this->normalizeAddress($command['address']);
        $reason = trim($command['reason']);
        abort_if($reason === '', 422, __('order::amendments.reason-required'));
        $expectedRevision = (int) $command['expected_revision'];
        $fingerprint = hash('sha256', json_encode([$actorId, $expectedRevision, $reason, $address], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenantId, $orderId, $actorId, $command, $address, $reason, $expectedRevision, $fingerprint): OrderAddressCorrection {
            $order = $this->orders->lockedForMutation($tenantId, $orderId);
            $history = $this->addresses->corrections($tenantId, $orderId);
            $existing = (clone $history)->where('command_id', $command['command_id'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, __('order::amendments.command-conflict'));

                return $existing;
            }

            $last = $history->latest('revision')->first();
            abort_unless(($last?->revision ?? 0) === $expectedRevision, 409, __('order::amendments.revision-conflict'));
            $this->guard->assertEditable($order);

            $original = $this->addresses->original($tenantId, $orderId);
            $before = $last?->address ?? $original;
            abort_unless($original !== null && $before !== null && is_array($order->shipping_selection),
                409, __('order::amendments.address-quote-unavailable'));
            abort_if($this->normalizeAddress($before) === $address, 422, __('order::amendments.address-unchanged'));

            $this->shipping->assertSameService($tenantId, $original, $address, $order->shipping_selection);

            return $this->addresses->record([
                'tenant_id' => $tenantId,
                'order_id' => $orderId,
                'actor_id' => $actorId,
                'command_id' => $command['command_id'],
                'revision' => $expectedRevision + 1,
                'reason' => $reason,
                'fingerprint' => $fingerprint,
                'before_address' => $before,
                'address' => $address,
            ]);
        }, 3);
    }

    private function normalizeAddress(array $address): array
    {
        $normalized = [];
        foreach (OrderAddressCorrectionRepository::ADDRESS_FIELDS as $field) {
            $value = trim((string) ($address[$field] ?? ''));
            $normalized[$field] = $value === '' ? null : $value;
        }
        $normalized['country'] = strtoupper((string) $normalized['country']);
        $normalized['phone'] = PhoneNormalizer::normalizePhone((string) $normalized['phone']);

        return $normalized;
    }

    private function assertTenant(int $tenantId): void
    {
        abort_unless($this->tenant->id() === $tenantId, 404);
    }
}
