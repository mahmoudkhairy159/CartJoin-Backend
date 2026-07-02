<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Faqs\App\Models\Faq;

class FaqRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Faq::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a FAQ.
     */
    public function toggleIsActive(int $id): bool
    {
        $faq = $this->model->findOrFail($id);

        return $faq->update(['is_active' => ! $faq->is_active]);
    }

    /**
     * Reorder FAQs by updating sort_order to match the given ordered IDs.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        if (empty($orderedIds)) {
            return;
        }

        $caseClauses = [];
        $bindings = [];

        foreach (array_values($orderedIds) as $position => $id) {
            $caseClauses[] = 'WHEN ? THEN ?';
            $bindings[] = (int) $id;
            $bindings[] = $position;
        }

        $placeholders = implode(',', array_fill(0, count($orderedIds), '?'));
        $bindings = array_merge($bindings, array_map('intval', array_values($orderedIds)));

        DB::update(
            'UPDATE '.$this->model->getTable()." SET sort_order = CASE id \n"
            .implode(' ', $caseClauses)
            ." ELSE sort_order END WHERE id IN ({$placeholders})",
            $bindings
        );
    }
}
