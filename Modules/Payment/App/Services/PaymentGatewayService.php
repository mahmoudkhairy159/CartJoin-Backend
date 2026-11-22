<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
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
        unset($data['tenant_id']);

        return DB::transaction(function () use ($data, $id, $tenantId): PaymentGateway {
            // Payment initiation locks the tenant before publishing its local
            // attempt. Credential replacement must observe that same ordering.
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $gateway = $this->repository->findById($id, $tenantId, lock: true);
            $active = (bool) ($data['is_active'] ?? $gateway->is_active);

            if ($gateway->provider === PaymentGatewayProvider::PAYMOB) {
                if (array_key_exists('config', $data)) {
                    $this->guardCredentialReplacement($tenantId);
                    $this->guardActiveProviderConfig($gateway->provider, $active, $data['config']);
                } elseif ($active) {
                    try {
                        $this->guardActiveProviderConfig($gateway->provider, $active, $gateway->decryptConfig());
                    } catch (DecryptException) {
                        throw ValidationException::withMessages(['config' => __('payment::app.replace-unreadable-gateway-config')]);
                    }
                }
            }

            return $this->repository->updateLockedGateway($gateway, $data);
        }, attempts: 3);
    }

    private function guardCredentialReplacement(int $tenantId): void
    {
        $hasOpenAttempt = PaymentIntent::query()
            ->where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProvider::PAYMOB->value)
            ->whereIn('status', [
                PaymentIntentStatusCode::PENDING->value,
                PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value,
            ])->exists();

        if ($hasOpenAttempt || Payment::query()
            ->where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProvider::PAYMOB->value)
            ->whereIn('status', [PaymentStatusCode::PENDING->value, PaymentStatusCode::AWAITING_CONFIRMATION->value, PaymentStatusCode::PENDING_APPROVAL->value])
            ->exists()) {
            throw ValidationException::withMessages(['config' => __('payment::app.gateway-credentials-in-use')]);
        }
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
        $hosted = PaymobGateway::hostedMethods($config ?? []);
        if ($hosted !== [] || ! empty($config['public_key']) || ! empty($config['secret_key'])) {
            $required = [...$required, 'public_key', 'secret_key'];
            foreach (['integration_id', ...array_keys($hosted)] as $key) {
                if (! filter_var($config[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    throw ValidationException::withMessages(["config.$key" => __('payment::app.integration-id-invalid')]);
                }
            }
        }
        $missing = array_filter($required, fn (string $key) => empty($config[$key] ?? null));

        if ($missing !== []) {
            throw ValidationException::withMessages(['config' => __('payment::app.missing-gateway-config', ['keys' => implode(', ', $missing)])]);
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
