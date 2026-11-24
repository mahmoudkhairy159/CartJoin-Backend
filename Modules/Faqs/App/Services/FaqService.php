<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Exports\FaqsExport;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;
use Modules\Faqs\App\Repositories\FaqRepository;
use Modules\Faqs\App\Support\FaqContent;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqService extends BaseService implements FaqServiceInterface
{
    public function __construct(
        protected FaqRepository $faqRepository,
        private readonly FaqCategoryRepository $categoryRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->faqRepository;
    }

    /**
     * Create a FAQ. Tenant identity is never trusted from the request body
     * for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        $tenantId = $this->currentGuardIsAdmin() ? (int) ($data['tenant_id'] ?? 0) : $this->requireTenantId();

        return DB::transaction(function () use ($data, $tenantId): Model {
            $data['tenant_id'] = $tenantId;

            return parent::createOne($this->prepareWrite(new Faq, $data, $tenantId));
        });
    }

    /**
     * Update a FAQ. Tenant identity is immutable for scoped guards —
     * strip client-supplied tenant_id to prevent cross-tenant injection.
     */
    public function updateOne(array $data, int $id): bool
    {
        $tenantScope = $this->currentGuardIsAdmin() ? null : $this->requireTenantId();
        if ($tenantScope !== null) {
            unset($data['tenant_id']);
        }

        return DB::transaction(function () use ($data, $id, $tenantScope): bool {
            $faq = $this->faqRepository->lockForWrite($id, $tenantScope);
            $tenantId = (int) ($data['tenant_id'] ?? $faq->tenant_id);
            if ($tenantId !== (int) $faq->tenant_id && $faq->faq_category_id !== null && ! array_key_exists('faq_category_id', $data)) {
                throw ValidationException::withMessages(['faq_category_id' => __('faqs::app.publication.move-category-required')]);
            }

            return parent::updateOne($this->prepareWrite($faq, $data, $tenantId), $id);
        });
    }

    /**
     * Find a single FAQ scoped to a specific tenant.
     * Delegates to the repository-scoped lookup so the tenant filter is
     * structural at the SQL level, not an ad hoc comparison.
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model
    {
        return $this->faqRepository->findOneByIdForTenant($id, $tenantId, $with);
    }

    public function toggleIsActive(int $id, int $tenantId): bool
    {
        $this->changePublication($id, $tenantId, null);

        return true;
    }

    public function setPublication(int $id, int $tenantId, bool $active): Faq
    {
        return $this->changePublication($id, $tenantId, $active);
    }

    private function changePublication(int $id, int $tenantId, ?bool $active): Faq
    {
        return DB::transaction(function () use ($id, $tenantId, $active): Faq {
            $faq = $this->faqRepository->lockForWrite($id, $tenantId);
            $active ??= ! (bool) $faq->is_active;
            $faq->update($active
                ? $this->prepareWrite($faq, ['is_active' => 1], $tenantId)
                : ['is_active' => 0]);

            return $faq;
        });
    }

    private function prepareWrite(Faq $faq, array $data, int $tenantId): array
    {
        if (($data['sort_order'] ?? null) === null) {
            unset($data['sort_order']);
        }

        $data = FaqContent::prepareTranslations($faq, $data);
        $active = (bool) ($data['is_active'] ?? $faq->is_active ?? Faq::IS_ACTIVE);
        $categoryId = array_key_exists('faq_category_id', $data) ? $data['faq_category_id'] : $faq->faq_category_id;
        if ($active) {
            FaqContent::requireCompleteTranslations($faq, $data);
        }
        if ($categoryId === null && $active) {
            $data['faq_category_id'] = $this->categoryRepository->generalForTenant($tenantId)->id;

            return $data;
        }
        if ($categoryId === null) {
            return $data;
        }

        try {
            $category = $this->categoryRepository->lockForWrite((int) $categoryId, $tenantId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['faq_category_id' => __('faqs::app.publication.category-required')]);
        }
        if ($active && ! $category->is_active) {
            throw ValidationException::withMessages(['faq_category_id' => __('faqs::app.publication.category-required')]);
        }

        return $data;
    }

    public function publicList(int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->faqRepository->publicQuery($tenantId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function publicDetail(int $id, int $tenantId): Faq
    {
        return $this->faqRepository->publicQuery($tenantId)->whereKey($id)->firstOrFail();
    }

    public function helpfulness(Faq $faq, ?string $viewer): array
    {
        return $this->faqRepository->helpfulness($faq, $viewer);
    }

    public function saveHelpfulness(int $id, int $tenantId, string $viewer, bool $helpful): array
    {
        return DB::transaction(function () use ($id, $tenantId, $viewer, $helpful): array {
            $faq = $this->faqRepository->publicQuery($tenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->faqRepository->recordHelpfulness($faq, $viewer, $helpful);

            return $this->faqRepository->helpfulness($faq, $viewer);
        });
    }

    public function reorder(array $orderedIds, int $tenantId): void
    {
        $this->faqRepository->reorder($orderedIds, $tenantId);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->faqRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('faqs::app.export.no_faqs_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new FaqsExport($filters, $chunkSize);
            $fileName = 'faqs_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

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

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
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
