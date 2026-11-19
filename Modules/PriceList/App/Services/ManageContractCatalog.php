<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\ManageContractCatalogInterface;
use Modules\PriceList\App\Repositories\ContractCatalogRepository;

final readonly class ManageContractCatalog implements ManageContractCatalogInterface
{
    public function __construct(
        private TenantContextInterface $tenant,
        private ContractCatalogRepository $records,
        private ContractCatalogInterface $catalog,
    ) {}

    public function overview(): array
    {
        $tenantId = $this->tenant->id() ?? abort(404);

        return [
            'enabled' => $this->catalog->enabled($tenantId),
            'companies' => $this->records->companies($tenantId)->orderBy('name')->get(['id', 'name']),
            'locations' => $this->records->locations($tenantId)->orderBy('name')->get(['id', 'name', 'company_id']),
            'channels' => $this->records->channels($tenantId)->orderBy('name')->get(['id', 'name', 'host']),
            'memberships' => $this->records->memberships($tenantId)->orderByDesc('id')->limit(100)->get(['user_id', 'location_id']),
            'assortment' => $this->records->assortment($tenantId)->orderByDesc('id')->limit(100)->get(['product_id', 'company_id', 'location_id', 'channel_id']),
        ];
    }

    public function save(string $kind, array $data): array
    {
        $tenantId = $this->writableTenant();

        return DB::transaction(function () use ($tenantId, $kind, $data): array {
            // Serialize configuration changes against one stable tenant row.
            abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(), 404);
            $now = now();
            return match ($kind) {
                'companies' => $this->storeNamed($tenantId, 'pricing_companies', ['name' => $data['name']]),
                'locations' => $this->storeLocation($tenantId, $data),
                'channels' => $this->storeNamed($tenantId, 'pricing_storefront_channels', ['host' => mb_strtolower($data['host'])], ['name' => $data['name']]),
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
            'memberships' => $this->records->memberships($tenantId)->where('user_id', $id)->delete(),
            'assortment' => $this->records->assortment($tenantId)->where('product_id', $id)->delete(),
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
        if ($assignments['company_id'] !== null && ! $this->records->companies($tenantId)->where('id', $assignments['company_id'])->exists()) {
            abort(404);
        }
        if ($assignments['location_id'] !== null) {
            $location = $this->records->locations($tenantId)->where('id', $assignments['location_id'])->first();
            abort_if($location === null, 404);
            if ($assignments['company_id'] !== null && (int) $location->company_id !== (int) $assignments['company_id']) {
                throw ValidationException::withMessages(['location_id' => __('pricelist::contracts.invalid_assignment')]);
            }
        }
        if ($assignments['channel_id'] !== null && ! $this->records->channels($tenantId)->where('id', $assignments['channel_id'])->exists()) {
            abort(404);
        }

        return $changed;
    }

    private function storeNamed(int $tenantId, string $table, array $key, array $values = []): array
    {
        $identity = ['tenant_id' => $tenantId, ...$key];
        $row = DB::table($table)->where($identity)->first();
        if ($row !== null) {
            if ($values !== []) {
                DB::table($table)->where($identity)->update([...$values, 'updated_at' => now()]);
            }

            return ['id' => (int) $row->id];
        }

        return ['id' => DB::table($table)->insertGetId([...$identity, ...$values, 'created_at' => now(), 'updated_at' => now()])];
    }

    private function storeLocation(int $tenantId, array $data): array
    {
        abort_unless($this->records->companies($tenantId)->where('id', $data['company_id'])->exists(), 404);

        return $this->storeNamed($tenantId, 'pricing_company_locations', Arr::only($data, ['company_id', 'name']));
    }

    private function storeMember(int $tenantId, array $data, \DateTimeInterface $now): array
    {
        abort_unless($this->records->locations($tenantId)->where('id', $data['location_id'])->exists()
            && $this->records->activeCustomers($tenantId)->where('users.id', $data['user_id'])->exists(), 404);
        DB::table('pricing_company_memberships')->upsert(
            [['tenant_id' => $tenantId, ...$data, 'created_at' => $now, 'updated_at' => $now]],
            ['tenant_id', 'user_id'], ['location_id', 'updated_at'],
        );

        return $data;
    }

    private function storeAssortment(int $tenantId, array $data, \DateTimeInterface $now): array
    {
        abort_unless(DB::table('products')->where('tenant_id', $tenantId)->where('id', $data['product_id'])->exists(), 404);
        $target = array_replace(array_fill_keys(['company_id', 'location_id', 'channel_id'], null), $this->assignments($tenantId, $data));
        if (array_filter($target) === []) {
            throw ValidationException::withMessages(['company_id' => __('pricelist::contracts.assignment_required')]);
        }
        DB::table('pricing_product_access')->upsert(
            [['tenant_id' => $tenantId, 'product_id' => $data['product_id'], ...$target, 'created_at' => $now, 'updated_at' => $now]],
            ['tenant_id', 'product_id'], [...array_keys($target), 'updated_at'],
        );

        return ['product_id' => $data['product_id'], ...$target];
    }

    private function writableTenant(): int
    {
        $tenantId = $this->tenant->id() ?? abort(404);
        abort_unless($this->catalog->enabled($tenantId), 404);

        return $tenantId;
    }
}
