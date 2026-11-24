<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Exports\FaqCategoriesExport;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;
use Modules\Faqs\App\Support\FaqContent;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqCategoryService extends BaseService implements FaqCategoryServiceInterface
{
    public function __construct(
        protected FaqCategoryRepository $faqCategoryRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->faqCategoryRepository;
    }

    /**
     * Create a FAQ category. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        if (! $this->currentGuardIsAdmin()) {
            $data['tenant_id'] = $this->requireTenantId();
        }

        return parent::createOne($this->prepareWrite(new FaqCategory, $data));
    }

    /**
     * Update a FAQ category. Tenant identity is immutable for scoped guards —
     * strip client-supplied tenant_id to prevent cross-tenant injection.
     */
    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id']);
        $tenantScope = $this->currentGuardIsAdmin() ? null : $this->requireTenantId();

        return DB::transaction(function () use ($data, $id, $tenantScope): bool {
            $category = $this->faqCategoryRepository->lockForWrite($id, $tenantScope);

            return parent::updateOne($this->prepareWrite($category, $data), $id);
        });
    }

    public function deleteOne(int $id): bool
    {
        $tenantScope = $this->currentGuardIsAdmin() ? null : $this->requireTenantId();

        return DB::transaction(function () use ($id, $tenantScope): bool {
            $category = $this->faqCategoryRepository->lockForWrite($id, $tenantScope);
            if ($category->is_general) {
                $this->conflict(__('faqs::app.publication.general-must-stay-active'));
            }
            if (DB::table('faqs')->where('faq_category_id', $category->id)->exists()) {
                $this->conflict(__('faqs::app.publication.category-in-use'));
            }

            return parent::deleteOne($id);
        });
    }

    /**
     * Find a single FAQ category scoped to a specific tenant.
     * Delegates to the repository-scoped lookup so the tenant filter is
     * structural at the SQL level, not an ad hoc comparison.
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model
    {
        return $this->faqCategoryRepository->findOneByIdForTenant($id, $tenantId, $with);
    }

    public function toggleIsActive(int $id, int $tenantId): bool
    {
        $this->changePublication($id, $tenantId, null);

        return true;
    }

    public function setPublication(int $id, int $tenantId, bool $active): FaqCategory
    {
        return $this->changePublication($id, $tenantId, $active);
    }

    private function changePublication(int $id, int $tenantId, ?bool $active): FaqCategory
    {
        return DB::transaction(function () use ($id, $tenantId, $active): FaqCategory {
            $category = $this->faqCategoryRepository->lockForWrite($id, $tenantId);
            $active ??= ! (bool) $category->is_active;
            $category->update($this->prepareWrite($category, ['is_active' => (int) $active]));

            return $category;
        });
    }

    private function prepareWrite(FaqCategory $category, array $data): array
    {
        unset($data['is_general']);
        $data = FaqContent::prepareTranslations($category, $data);
        if (($data['sort_order'] ?? null) === null) {
            unset($data['sort_order']);
        }

        $active = (bool) ($data['is_active'] ?? $category->is_active ?? FaqCategory::IS_ACTIVE);
        if ($category->is_general && ! $active) {
            $this->conflict(__('faqs::app.publication.general-must-stay-active'));
        }
        if ($active) {
            FaqContent::requireCompleteTranslations($category, $data);
        }

        return $data;
    }

    private function conflict(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'statusCode' => 409,
            'message' => $message,
        ], 409));
    }

    public function publicList(int $tenantId, int $perPage, array $filters = []): LengthAwarePaginator
    {
        return $this->faqCategoryRepository->publicQuery($tenantId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function publicDetail(int $id, int $tenantId): FaqCategory
    {
        return $this->faqCategoryRepository->publicQuery($tenantId)->whereKey($id)->firstOrFail();
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->faqCategoryRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('faqs::app.export.no_faq_categories_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new FaqCategoriesExport($filters, $chunkSize);
            $fileName = 'faq_categories_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('faqs::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api';
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     *
     * vendor-api is intentionally excluded: VendorAdmin has no tenant_id column,
     * so looping it would stamp 0. The vendor surface is read-only and resolves
     * its tenant via ResolveVendorTenantMiddleware + X-Tenant-ID.
     */
    private function requireTenantId(): int
    {
        return app(TenantContextInterface::class)->id() ?? throw new Exception(__('basemodule::app.unauthenticated'));
    }
}
