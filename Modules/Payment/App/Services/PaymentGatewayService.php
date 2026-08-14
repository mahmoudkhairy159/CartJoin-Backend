<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;

/**
 * CRUD service over PaymentGatewayRepository.
 *
 * BaseService already implements the generic surface BaseController calls, so
 * this only names its repository and adds the tenant-scoped operations the
 * Tenant controller needs — which is what lets that controller stop talking
 * to the repository directly.
 */
class PaymentGatewayService extends BaseService implements PaymentGatewayServiceInterface
{
    public function __construct(
        private readonly PaymentGatewayRepository $repository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->repository;
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->list($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $id, int $tenantId): PaymentGateway
    {
        return $this->repository->findById($id, $tenantId);
    }

    /**
     * tenant_id is applied from resolved context here, overwriting anything
     * the payload carried — it must never come from the request body.
     */
    public function createForTenant(array $data, int $tenantId): PaymentGateway
    {
        $data['tenant_id'] = $tenantId;

        $this->guardActiveProviderConfig(
            PaymentGatewayProvider::tryFrom((string) ($data['provider'] ?? '')),
            (bool) ($data['is_active'] ?? false),
            $data['config'] ?? null,
        );

        return $this->repository->create($data);
    }

    public function updateForTenant(array $data, int $id, int $tenantId): PaymentGateway
    {
        // Ownership first: a cross-tenant id must 404 before any write.
        $gateway = $this->repository->findById($id, $tenantId);

        unset($data['tenant_id']);

        $this->guardActiveProviderConfig(
            $gateway->provider,
            (bool) ($data['is_active'] ?? $gateway->is_active),
            array_key_exists('config', $data) ? $data['config'] : $gateway->decryptConfig(),
        );

        return $this->repository->update($data, $id);
    }

    /**
     * An active Paymob gateway with null/partial credentials would appear
     * selectable to customers and then fail on the first checkout/webhook —
     * required credentials must be present whenever a provider is (or is
     * being made) active (BUG-008).
     */
    protected function guardActiveProviderConfig(?PaymentGatewayProvider $provider, bool $isActive, ?array $config): void
    {
        if (! $isActive || $provider !== PaymentGatewayProvider::PAYMOB) {
            return;
        }

        $required = ['api_key', 'integration_id', 'hmac_secret'];
        $missing = array_filter($required, fn (string $key) => empty($config[$key] ?? null));

        if ($missing !== []) {
            throw new \InvalidArgumentException(
                'An active Paymob gateway requires: '.implode(', ', $required).'.'
            );
        }
    }

    public function deleteForTenant(int $id, int $tenantId): bool
    {
        $gateway = $this->repository->findById($id, $tenantId);

        // Hard-deleting removes the encrypted credentials outright. Any
        // payment ever captured through this gateway (of any status, not
        // just in-flight) may still need webhook verification or a refund
        // dispatch — deleting the row would permanently strand that
        // capability. Deactivating (is_active = false) is the safe way to
        // stop new checkout selection (BUG-008).
        $hasHistory = Payment::where('tenant_id', $tenantId)
            ->where('provider', $gateway->provider)
            ->exists();

        if ($hasHistory) {
            throw new \InvalidArgumentException(
                'This gateway has payment history and cannot be deleted. Deactivate it instead.'
            );
        }

        return $this->repository->delete($id);
    }
}
