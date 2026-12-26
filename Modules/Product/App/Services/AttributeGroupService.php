<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Product\App\Contracts\AttributeGroupServiceInterface;

class AttributeGroupService extends BaseService implements AttributeGroupServiceInterface
{
    public function __construct(
        protected CrudRepositoryInterface $groupRepository
    ) {}

    protected function getRepository(): CrudRepositoryInterface
    {
        return $this->groupRepository;
    }

    public function createOne(array $data): Model
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);

            $tenantId = $this->resolvedTenantId();
            if ($tenantId === null) {
                throw new Exception(__('basemodule::app.unauthenticated'));
            }
            $data['tenant_id'] = $tenantId;
        }

        return parent::createOne($data);
    }

    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        return parent::updateOne($data, $id);
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
