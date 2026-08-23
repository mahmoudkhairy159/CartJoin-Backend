<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Faqs\App\Models\Faq;

class FaqRepository extends CustomBaseRepository
{
    public function __construct(
        Application $app,
        private readonly TenantContextInterface $tenantContext,
    ) {
        parent::__construct($app);
    }

    public function model(): string
    {
        return Faq::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * Find a single FAQ scoped to a specific tenant.
     *
     * A wrong tenant is indistinguishable from a missing record (404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $tenantId = $this->tenantContext->id() ?? $tenantId;
        $query = $this->model->newQuery()
            ->where('id', $id)
            ->where('tenant_id', $tenantId);

        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->firstOrFail();
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a FAQ.
     *
     * When $tenantId is provided (scoped guards), the lookup is tenant-scoped
     * so a cross-tenant toggle throws ModelNotFoundException (→ 404).
     * When null (Admin), the current unscoped behavior is preserved.
     */
    public function toggleIsActive(int $id, int $tenantId): bool
    {
        $faq = $this->findOneByIdForTenant($id, $tenantId);

        return $faq->update(['is_active' => ! $faq->is_active]);
    }

    /**
     * Reorder FAQs by rewriting sort_order to match the given ordered IDs.
     *
     * `sort_order` is a flat, tenant-wide ordering — `User\FaqController::index`
     * serves the storefront list as `sort_order asc` across the whole tenant,
     * with no grouping by category. It therefore has to stay a *total* order.
     *
     * $orderedIds may be a subset of the tenant's FAQs: the admin reorder dialog
     * can be filtered to one category. Numbering only the submitted rows from a
     * fixed base would repeat positions already held by FAQs outside the subset
     * and leave the storefront order arbitrary. Instead the submitted rows are
     * rearranged *among the slots they already occupy* in the tenant-wide order,
     * and the whole tenant is then renumbered densely from 1:
     *
     *   - a full-set reorder yields exactly the submitted order, 1..N;
     *   - a subset reorder rearranges those rows relative to one another while
     *     every other FAQ keeps its position;
     *   - the result is always dense and duplicate-free, which also repairs rows
     *     left sharing a sort_order (or holding NULL) by earlier writes.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds, int $tenantId): void
    {
        // Deduplicated defensively: a repeated id would consume fewer slots than
        // it supplies entries and silently drop another FAQ from the order.
        // `ReorderFaqsRequest` rejects duplicates first, with a 422.
        $orderedIds = array_values(array_unique(array_map('intval', $orderedIds)));

        if (empty($orderedIds)) {
            return;
        }

        $tenantId = $this->tenantContext->id() ?? $tenantId;

        DB::transaction(function () use ($orderedIds, $tenantId): void {
            $table = $this->model->getTable();

            // Lock the tenant's rows so two concurrent reorders cannot both read
            // the same slots and interleave their renumbering.
            $current = $this->model->newQuery()
                ->where('tenant_id', $tenantId)
                ->orderByRaw('sort_order IS NULL, sort_order asc, id asc')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            if (array_diff($orderedIds, $current) !== []) {
                throw (new ModelNotFoundException)->setModel(Faq::class);
            }

            // Positions the submitted rows hold today, ascending. Writing the new
            // order back into exactly these slots is what leaves everything else
            // untouched on a filtered reorder.
            $slots = [];
            foreach ($current as $position => $id) {
                if (in_array($id, $orderedIds, true)) {
                    $slots[] = $position;
                }
            }

            foreach ($slots as $slotIndex => $position) {
                $current[$position] = $orderedIds[$slotIndex];
            }

            $caseClauses = [];
            $bindings = [];

            foreach ($current as $position => $id) {
                $caseClauses[] = 'WHEN ? THEN ?';
                $bindings[] = $id;
                $bindings[] = $position + 1;
            }

            $placeholders = implode(',', array_fill(0, count($current), '?'));
            $bindings = array_merge($bindings, $current);
            $bindings[] = $tenantId;

            DB::update(
                'UPDATE '.$table." SET sort_order = CASE id \n"
                .implode(' ', $caseClauses)
                ." ELSE sort_order END WHERE id IN ({$placeholders}) AND tenant_id = ?",
                $bindings
            );
        });
    }
}
