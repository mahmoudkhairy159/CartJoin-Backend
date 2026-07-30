<?php

declare(strict_types=1);

namespace Modules\Category\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Exports\CategoriesExport;
use Modules\Category\App\Repositories\CategoryRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CategoryService extends BaseService implements CategoryServiceInterface
{
    /**
     * Maximum allowed nesting depth. Root = level 1, deepest leaf = level 5.
     */
    protected const MAX_DEPTH = 5;

    public function __construct(
        protected CategoryRepository $categoryRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->categoryRepository;
    }

    /**
     * Create a category. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        // Enforce nesting depth before creating.
        $this->enforceDepthOnCreate($data);

        if ($this->currentGuardIsAdmin()) {
            // Admin is global; the request must supply a validated tenant_id.
            return parent::createOne($data);
        }

        // Tenant/User/Vendor surface: strip any client-supplied tenant_id and stamp from guard.
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            // Tenant identity is immutable for scoped guards.
            unset($data['tenant_id']);
        }

        // Enforce nesting depth before updating (covers parent_id moves).
        $this->enforceDepthOnUpdate($data, $id);

        return parent::updateOne($data, $id);
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        return $this->categoryRepository->toggleIsActive($id, $tenantId);
    }

    /**
     * Find a single category scoped to a specific tenant.
     *
     * Cross-tenant requests throw ModelNotFoundException (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model
    {
        return $this->categoryRepository->findOneByIdForTenant($id, $tenantId, $with, $selected, $withCount);
    }

    public function getTree(int $tenantId, bool $activeOnly = true)
    {
        return $this->categoryRepository->getTree($tenantId, $activeOnly);
    }

    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return $this->categoryRepository->listForDropdown($filters, $perPage);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->categoryRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('category::app.export.no_categories_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new CategoriesExport($filters, $chunkSize);
            $fileName = 'categories_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('category::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the authenticated tenant id from any scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }

    /**
     * Reject create if the target parent's depth + 1 would exceed MAX_DEPTH.
     * On create, subtree depth below the new node is always 0.
     */
    protected function enforceDepthOnCreate(array $data): void
    {
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId === null || $parentId === 0) {
            return; // root category (level 1) — always allowed
        }

        $parentDepth = $this->computeAncestorDepth($parentId);

        if ($parentDepth + 1 > self::MAX_DEPTH) {
            $this->throwDepthExceeded();
        }
    }

    /**
     * Reject update/move if the target parent's depth + the moved node's
     * subtree max depth would exceed MAX_DEPTH.
     *
     * Considers the deepest descendant under the node being moved.
     */
    protected function enforceDepthOnUpdate(array $data, int $categoryId): void
    {
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId === null || $parentId === 0) {
            return; // moving to root (level 1) — always allowed
        }

        $parentDepth = $this->computeAncestorDepth($parentId);
        $subtreeDepth = $this->computeSubtreeDepth($categoryId);

        if ($parentDepth + 1 + $subtreeDepth > self::MAX_DEPTH) {
            $this->throwDepthExceeded();
        }
    }

    /**
     * Compute the depth of a node by walking its parent chain.
     * Root (parent_id = null) → depth 1.
     * Bounded loop with cycle guard.
     */
    protected function computeAncestorDepth(int $nodeId): int
    {
        $depth = 1;
        $currentId = $nodeId;
        $visited = [];

        while ($currentId !== null) {
            // Cycle guard: if we've visited this node, stop to prevent infinite loop.
            if (isset($visited[$currentId])) {
                break;
            }
            $visited[$currentId] = true;

            $node = $this->categoryRepository->model->newQuery()
                ->where('id', $currentId)
                ->select('id', 'parent_id')
                ->first();

            if ($node === null || $node->parent_id === null) {
                break;
            }

            $depth++;
            $currentId = (int) $node->parent_id;
        }

        return $depth;
    }

    /**
     * Compute the max depth of the subtree rooted at the given node.
     * Returns 0 for a leaf (no children).
     */
    protected function computeSubtreeDepth(int $nodeId): int
    {
        $node = $this->categoryRepository->model->newQuery()
            ->where('id', $nodeId)
            ->with('childrenRecursive')
            ->first();

        if ($node === null) {
            return 0;
        }

        return $this->maxDepthOfChildren($node->childrenRecursive);
    }

    /**
     * Recursively find the max depth of a children collection.
     * Each level adds 1 to the deepest child's depth.
     */
    protected function maxDepthOfChildren($children): int
    {
        if ($children === null || $children->isEmpty()) {
            return 0;
        }

        $maxChildDepth = 0;

        foreach ($children as $child) {
            $childDepth = 1 + $this->maxDepthOfChildren($child->childrenRecursive);
            $maxChildDepth = max($maxChildDepth, $childDepth);
        }

        return $maxChildDepth;
    }

    /**
     * Throw a ValidationException for exceeded nesting depth (→ 422).
     */
    protected function throwDepthExceeded(): void
    {
        throw ValidationException::withMessages([
            'parent_id' => __('category::app.categories.max-nesting-depth-exceeded'),
        ]);
    }
}
