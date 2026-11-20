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
}
