<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\ContractCatalogRepositoryInterface;
use Modules\PriceList\App\Contracts\ManageContractCatalogInterface;

final readonly class ManageContractCatalog implements ManageContractCatalogInterface
{
    public function __construct(
        private TenantContextInterface $tenant,
        private ContractCatalogRepositoryInterface $records,
        private ContractCatalogInterface $catalog,
    ) {}

    public function overview(): array
    {
        $tenantId = $this->tenant->id() ?? abort(404);

        return [
            'enabled' => $this->catalog->enabled($tenantId),
            ...$this->records->overview($tenantId),
        ];
    }

    public function save(string $kind, array $data): array
    {
        $tenantId = $this->writableTenant();

        return DB::transaction(function () use ($tenantId, $kind, $data): array {
            // Serialize configuration changes against one stable tenant row.
            abort_unless($this->records->lockTenant($tenantId), 404);
            $now = now();

            return match ($kind) {
                'companies' => $this->records->storeCompany($tenantId, $data['name']),
                'locations' => $this->storeLocation($tenantId, $data),
                'channels' => $this->records->storeChannel($tenantId, mb_strtolower($data['host']), $data['name']),
                'memberships' => $this->storeMember($tenantId, $data, $now),
                'assortment' => $this->storeAssortment($tenantId, $data, $now),
                default => abort(404),
            };
        }, 3);
    }

    public function remove(string $kind, int $id): void
    {
        $tenantId = $this->writableTenant();
        $deleted = match ($kind) {
            'memberships' => $this->records->removeMember($tenantId, $id),
            'assortment' => $this->records->removeRule($tenantId, $id),
            default => abort(404),
        };
        abort_if($deleted === 0, 404);
    }

    public function assignments(int $tenantId, array $input, array $existing = []): array
    {
        $fields = ['company_id', 'location_id', 'channel_id'];
        $changed = Arr::only($input, $fields);
        if ($changed !== [] && auth('tenant-api')->check()) {
            $previous = array_replace(array_fill_keys($fields, null), Arr::only($existing, $fields));
            $differs = collect($changed)->contains(fn ($value, $key): bool => (string) $value !== (string) $previous[$key]);
            abort_if($differs && ! auth('tenant-api')->user()->hasPermission('price_lists.manage_contracts'), 403);
        }
        $assignments = array_replace(array_fill_keys($fields, null), Arr::only($existing, $fields), $changed);
        if ($changed !== [] && array_filter($assignments) !== [] && ! $this->catalog->enabled($tenantId)) {
            throw ValidationException::withMessages(['company_id' => __('pricelist::contracts.disabled')]);
        }
        if ($assignments['company_id'] !== null && ! $this->records->hasCompany($tenantId, (int) $assignments['company_id'])) {
            abort(404);
        }
        if ($assignments['location_id'] !== null) {
            $location = $this->records->location($tenantId, (int) $assignments['location_id']);
            abort_if($location === null, 404);
            if ($assignments['company_id'] !== null && (int) $location->company_id !== (int) $assignments['company_id']) {
                throw ValidationException::withMessages(['location_id' => __('pricelist::contracts.invalid_assignment')]);
            }
        }
        if ($assignments['channel_id'] !== null && ! $this->records->hasChannel($tenantId, (int) $assignments['channel_id'])) {
            abort(404);
        }

        return $changed;
    }

    private function storeLocation(int $tenantId, array $data): array
    {
        abort_unless($this->records->hasCompany($tenantId, (int) $data['company_id']), 404);

        return $this->records->storeLocation($tenantId, (int) $data['company_id'], $data['name']);
    }

    private function storeMember(int $tenantId, array $data, \DateTimeInterface $now): array
    {
        abort_unless($this->records->location($tenantId, (int) $data['location_id']) !== null
            && $this->records->hasCustomer($tenantId, (int) $data['user_id']), 404);
        $this->records->storeMember($tenantId, (int) $data['user_id'], (int) $data['location_id'], $now);

        return $data;
    }

    private function storeAssortment(int $tenantId, array $data, \DateTimeInterface $now): array
    {
        abort_unless($this->records->hasProduct($tenantId, (int) $data['product_id']), 404);
        $target = array_replace(array_fill_keys(['company_id', 'location_id', 'channel_id'], null), $this->assignments($tenantId, $data));
        if (array_filter($target) === []) {
            throw ValidationException::withMessages(['company_id' => __('pricelist::contracts.assignment_required')]);
        }
        $this->records->storeRule($tenantId, (int) $data['product_id'], $target, $now);

        return ['product_id' => $data['product_id'], ...$target];
    }

    private function writableTenant(): int
    {
        $tenantId = $this->tenant->id() ?? abort(404);
        abort_unless($this->catalog->enabled($tenantId), 404);

        return $tenantId;
    }
}
