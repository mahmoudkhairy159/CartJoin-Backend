<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\resources\Admin\UserGroup\UserGroupCollection;
use Modules\PriceList\App\resources\Admin\UserGroup\UserGroupResource;

class UserGroupController extends BaseController
{
    public function __construct(
        protected UserGroupServiceInterface $userGroupService
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:user_groups.show')->only(['index', 'show']);
    }

    protected function getService(): UserGroupServiceInterface
    {
        return $this->userGroupService;
    }

    protected function resourceClass(): string
    {
        return UserGroupResource::class;
    }

    protected function collectionClass(): string
    {
        return UserGroupCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'tenantId', 'isDefault', 'dateRange'];

    protected function indexWith(): array
    {
        return ['tenant'];
    }

    protected function indexWithCount(): array
    {
        return ['users'];
    }

    protected function showWith(): array
    {
        return ['tenant'];
    }

    protected function showWithCount(): array
    {
        return ['users'];
    }

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
