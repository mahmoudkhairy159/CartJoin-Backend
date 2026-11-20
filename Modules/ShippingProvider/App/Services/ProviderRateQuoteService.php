<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\ShippingProvider\App\Contracts\ProviderRateQuoteServiceInterface;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Repositories\ProviderRateQuoteRepository;

class ProviderRateQuoteService extends BaseService implements ProviderRateQuoteServiceInterface
{
    public function __construct(
        private readonly ProviderRateQuoteRepository $rateQuoteRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->rateQuoteRepository;
    }

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->rateQuoteRepository->getAll(
            filters: $filters,
            with: ['provider', 'currency', 'shipment:id,tracking_number'],
        )->paginate(15);
    }

    public function createForTenant(int $tenantId, array $data): ProviderRateQuote
    {
        return DB::transaction(function () use ($tenantId, $data): ProviderRateQuote {
            if (isset($data['shipment_id'])) {
                $this->rateQuoteRepository->lockShipment($tenantId, (int) $data['shipment_id']);
            }

            return $this->rateQuoteRepository->createOne([...$data, 'tenant_id' => $tenantId]);
        }, 3);
    }

    /**
     * @throws \Exception when the quote does not exist or is owned by another tenant.
     */
    public function findOneForTenant(int $tenantId, int $id): ProviderRateQuote
    {
        $quote = ProviderRateQuote::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (! $quote) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $quote;
    }

    public function shipmentCosts(int $tenantId, int $shipmentId, bool $includeStatementAmounts): array
    {
        $shipment = $this->rateQuoteRepository->shipmentForCosts($tenantId, $shipmentId);

        return [
            'shipment_id' => (int) $shipment->id,
            'buyer_shipping_charges' => $shipment->order?->shippingCharges(),
            'carrier_quotes' => $this->rateQuoteRepository->shipmentCostQuotes($tenantId, $shipmentId)
                ->map(fn (ProviderRateQuote $quote): array => [
                    'id' => (int) $quote->id,
                    'provider_id' => (int) $quote->provider_id,
                    'provider_name' => $quote->provider?->name,
                    'provider_code' => $quote->provider?->code,
                    'currency' => $quote->currency?->code,
                    'amount' => $quote->amount,
                    'expires_at' => $quote->expires_at?->toIso8601String(),
                    'is_expired' => $quote->is_expired,
                ])->all(),
            'bosta_statement_totals' => $includeStatementAmounts
                ? $this->rateQuoteRepository->bostaStatementTotals($tenantId, $shipmentId)->map(fn ($entry): array => [
                    'currency' => $entry->currency,
                    'type' => \Modules\ShippingProvider\App\Enums\BostaStatementEntryType::from((int) $entry->type)->wireName(),
                    'amount' => bcadd((string) $entry->amount, '0.00', 2),
                ])->all() : null,
        ];
    }
}
