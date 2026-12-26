<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\Http\Requests\Tenant\UserGroup\AddMembersRequest;
use Modules\PriceList\App\Http\Requests\Tenant\UserGroup\IndexUserGroupMembersRequest;
use Modules\PriceList\App\Http\Requests\Tenant\UserGroup\StoreUserGroupRequest;
use Modules\PriceList\App\Http\Requests\Tenant\UserGroup\UpdateUserGroupRequest;
use Modules\PriceList\App\Models\UserGroup;
use Modules\PriceList\App\resources\Tenant\UserGroup\UserGroupCollection;
use Modules\PriceList\App\resources\Tenant\UserGroup\UserGroupResource;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UserGroupController extends BaseController
{
    public function __construct(
        protected UserGroupServiceInterface $userGroupService
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:user_groups.show')->only(['index', 'show', 'members', 'history']);
        $this->middleware('tenantPermission:user_groups.create')->only(['store']);
        $this->middleware('tenantPermission:user_groups.update')->only(['update', 'archive']);
        $this->middleware('tenantPermission:user_groups.destroy')->only(['destroy']);
        $this->middleware('tenantPermission:user_groups.manage_members')->only(['addMembers', 'removeMember']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'name',
        ];
    }

    public const INDEX_FILTERS = ['search', 'isDefault', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWithCount(): array
    {
        return ['users'];
    }

    protected function showWithCount(): array
    {
        return ['users'];
    }

    protected function createdMessage(): string
    {
        return __('pricelist::app.user-groups.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('pricelist::app.user-groups.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('pricelist::app.user-groups.deleted-successfully');
    }

    /**
     * Resolve the group, enforcing tenant ownership (cross-tenant → 404,
     * never 403 — anti-enumeration, constitution Principle I).
     */
    protected function requireTenantOwnership(int $id): UserGroup
    {
        $group = $this->userGroupService->findOneById($id);

        if ((int) $group->tenant_id !== (int) $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $group;
    }

    /**
     * Resolve tenant id lazily inside action methods (FlashSale pattern —
     * Laravel builds the controller once before middleware runs to gather
     * middleware, so the JWT guard may not yet be resolved in __construct).
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreUserGroupRequest $request): JsonResponse
    {
        try {
            $this->userGroupService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateUserGroupRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            if (! $this->userGroupService->deleteOne($id)) {
                return $this->errorResponse([], $this->notFoundMessage(), 404);
            }

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (ConflictHttpException $e) {
            return $this->errorResponse([], $e->getMessage(), 409);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function archive(int $id): JsonResponse
    {
        try {
            $this->userGroupService->archive($id);

            return $this->messageResponse(__('pricelist::app.user-groups.archived-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function members(IndexUserGroupMembersRequest $request, int $id): JsonResponse
    {
        try {
            $members = $this->userGroupService->getMembers($id, [
                'includeContactDetails' => (bool) auth('tenant-api')->user()?->hasPermission('users.show'),
            ], $request->perPage());

            return $this->successResponse($members);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function history(int $id): JsonResponse
    {
        return $this->successResponse($this->userGroupService->history($id));
    }

    public function addMembers(AddMembersRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $this->userGroupService->addMembers($id, $request->validated('user_ids'));

            return $this->messageResponse(__('pricelist::app.user-groups.members-added'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function removeMember(int $id, int $user): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            if (! $this->userGroupService->removeMember($id, $user)) {
                throw new \Exception(__('basemodule::app.not-found'));
            }

            return $this->messageResponse(__('pricelist::app.user-groups.member-removed'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
