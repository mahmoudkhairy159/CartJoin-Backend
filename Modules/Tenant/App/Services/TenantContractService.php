<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Contracts\TenantContractServiceInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Models\ContractAdditionalRequest;
use Modules\Tenant\App\Models\ContractVehicleType;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Tenant\App\Repositories\TenantContractRepository;

class TenantContractService implements TenantContractServiceInterface
{
    public function __construct(
        protected TenantContractRepository $tenantContractRepository,
        protected TenantServiceInterface $tenantService,
        protected TenantBranchServiceInterface $tenantBranchService,
        protected AdminServiceInterface $adminService,
    ) {}

    public function list(array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15)
    {
        return $this->tenantContractRepository
            ->getAll($filters, $with, $sortBy, $sortDirection)
            ->paginate($perPage);
    }

    public function find(int $id, array $with = [])
    {
        return $this->tenantContractRepository->getOneById($id, $with);
    }

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15)
    {
        return $this->tenantContractRepository
            ->getByTenantId($tenantId, $filters, $with, $sortBy, $sortDirection)
            ->paginate($perPage);
    }

    public function create(array $data)
    {
        $payload = $this->extractContractPayload($data);

        return DB::transaction(function () use ($payload) {
            if (filled($payload['new_tenant'])) {
                $tenant = $this->tenantService->create($payload['new_tenant']);
                $payload['data']['tenant_id'] = $tenant->id;
            }

            $supervisorIds = $this->createSupervisors($payload['new_supervisors'], $payload['supervisor_ids']);

            $contract = $this->tenantContractRepository->createOne($payload['data']);

            if (! empty($supervisorIds)) {
                $contract->supervisors()->sync($supervisorIds);
            }

            $branches = $this->createBranches(
                $payload['new_branches'],
                $payload['branches'],
                $payload['data']['tenant_id']
            );

            if (! empty($branches)) {
                $contract->branches()->sync($branches);
            }

            $this->createVehicleTypes($contract, $payload['vehicle_types']);
            $this->createAdditionalRequests($contract, $payload['additional_requests']);

            return $contract;
        });
    }

    public function update(int $id, array $data)
    {
        $payload = $this->extractContractPayload($data);

        return DB::transaction(function () use ($id, $payload) {
            if (filled($payload['new_tenant'])) {
                $tenant = $this->tenantService->create($payload['new_tenant']);
                $payload['data']['tenant_id'] = $tenant->id;
            }

            $contract = $this->tenantContractRepository->getOneById($id);
            $supervisorIds = $this->createSupervisors($payload['new_supervisors'], $payload['supervisor_ids']);

            $contract->update($payload['data']);

            if (! empty($supervisorIds)) {
                $contract->supervisors()->sync($supervisorIds);
            }

            $branches = $this->createBranches(
                $payload['new_branches'],
                $payload['branches'],
                $payload['data']['tenant_id'] ?? $contract->tenant_id
            );

            $contract->branches()->sync($branches);

            $this->syncVehicleTypes($contract, $payload['vehicle_types']);
            $this->syncAdditionalRequests($contract, $payload['additional_requests']);

            return $contract;
        });
    }

    public function delete(int $id)
    {
        return $this->tenantContractRepository->deleteOne($id);
    }

    private function extractContractPayload(array $data): array
    {
        if (array_key_exists('tenant_id', $data) && $data['tenant_id'] !== null) {
            $data['tenant_id'] = (int) $data['tenant_id'];
        }

        $payload = [
            'new_tenant' => $data['new_tenant'] ?? null,
            'new_supervisors' => $data['new_supervisors'] ?? [],
            'supervisor_ids' => $data['supervisor_ids'] ?? [],
            'branches' => $data['branches'] ?? [],
            'new_branches' => $data['new_branches'] ?? [],
            'vehicle_types' => $data['vehicle_types'] ?? [],
            'additional_requests' => $data['additional_requests'] ?? [],
        ];

        unset(
            $data['new_tenant'],
            $data['new_supervisors'],
            $data['supervisor_ids'],
            $data['branches'],
            $data['new_branches'],
            $data['vehicle_types'],
            $data['additional_requests']
        );

        $payload['data'] = $data;

        return $payload;
    }

    private function createSupervisors(array $newSupervisorsData, array $supervisorIds): array
    {
        foreach ($newSupervisorsData as $newSupervisorData) {
            unset($newSupervisorData['password_confirmation']);
            $supervisor = $this->adminService->createAdmin($newSupervisorData);
            $supervisorIds[] = $supervisor->id;
        }

        return $supervisorIds;
    }

    private function createBranches(array $newBranches, array $branches, int $tenantId): array
    {
        foreach ($newBranches as $branchData) {
            $branchData['tenant_id'] = $tenantId;
            $branch = $this->tenantBranchService->create($branchData);
            $branches[] = $branch->id;
        }

        return $branches;
    }

    private function createVehicleTypes(TenantContract $contract, array $vehicleTypes): void
    {
        foreach ($vehicleTypes as $vehicleType) {
            ContractVehicleType::create(array_merge($vehicleType, [
                'tenant_contract_id' => $contract->id,
            ]));
        }
    }

    protected function createAdditionalRequests(TenantContract $contract, array $additionalRequests): void
    {
        foreach ($additionalRequests as $requestData) {
            $translations = $this->extractTranslations($requestData);

            unset($requestData['en'], $requestData['ar']);

            $additionalRequest = $contract->additionalRequests()->create($requestData);

            foreach ($translations as $locale => $translationData) {
                $additionalRequest->translations()->create(array_merge($translationData, ['locale' => $locale]));
            }
        }
    }

    protected function syncVehicleTypes(TenantContract $contract, array $vehicleTypes): void
    {
        $existingIds = ContractVehicleType::query()
            ->where('tenant_contract_id', $contract->id)
            ->pluck('id')
            ->toArray();
        $keepIds = [];

        foreach ($vehicleTypes as $vehicleType) {
            if (! empty($vehicleType['id'])) {
                ContractVehicleType::where('id', $vehicleType['id'])
                    ->where('tenant_contract_id', $contract->id)
                    ->update($vehicleType);
                $keepIds[] = $vehicleType['id'];
            } else {
                $created = ContractVehicleType::create(array_merge($vehicleType, [
                    'tenant_contract_id' => $contract->id,
                ]));
                $keepIds[] = $created->id;
            }
        }

        $deleteIds = array_diff($existingIds, $keepIds);
        if (! empty($deleteIds)) {
            ContractVehicleType::whereIn('id', $deleteIds)->delete();
        }
    }

    protected function syncAdditionalRequests(TenantContract $contract, array $additionalRequests): void
    {
        $existingIds = $contract->additionalRequests()->pluck('id')->toArray();
        $keepIds = [];

        foreach ($additionalRequests as $requestData) {
            $translations = $this->extractTranslations($requestData);

            unset($requestData['en'], $requestData['ar']);

            if (! empty($requestData['id'])) {
                $additionalRequest = ContractAdditionalRequest::where('id', $requestData['id'])
                    ->where('tenant_contract_id', $contract->id)
                    ->firstOrFail();

                unset($requestData['id']);
                $additionalRequest->update($requestData);

                foreach ($translations as $locale => $translationData) {
                    $additionalRequest->translations()->updateOrCreate(
                        ['locale' => $locale],
                        $translationData
                    );
                }

                $keepIds[] = $additionalRequest->id;
            } else {
                $additionalRequest = $contract->additionalRequests()->create($requestData);

                foreach ($translations as $locale => $translationData) {
                    $additionalRequest->translations()->create(array_merge($translationData, ['locale' => $locale]));
                }

                $keepIds[] = $additionalRequest->id;
            }
        }

        $deleteIds = array_diff($existingIds, $keepIds);
        if (! empty($deleteIds)) {
            ContractAdditionalRequest::whereIn('id', $deleteIds)->delete();
        }
    }

    protected function extractTranslations(array $data): array
    {
        $translations = [];

        foreach (['en', 'ar'] as $locale) {
            if (isset($data[$locale])) {
                $translations[$locale] = $data[$locale];
            }
        }

        return $translations;
    }
}
