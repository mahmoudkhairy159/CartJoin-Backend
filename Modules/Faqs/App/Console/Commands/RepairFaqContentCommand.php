<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;
use Modules\Faqs\App\Support\FaqContent;

final class RepairFaqContentCommand extends Command
{
    protected $signature = 'faqs:repair-content {--tenant= : Limit the repair to one tenant} {--apply : Persist the repairs}';

    protected $description = 'Review legacy FAQ category and translation integrity.';

    public function handle(FaqCategoryRepository $categories): int
    {
        $tenant = $this->option('tenant');
        if ($tenant !== null && (filter_var($tenant, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)) {
            $this->error('The tenant option must be a positive ID.');

            return self::INVALID;
        }

        $apply = (bool) $this->option('apply');
        $faqCount = 0;
        $categoryCount = 0;

        $categoryQuery = FaqCategory::withoutGlobalScopes()->where('is_active', 1)
            ->when($tenant !== null, fn ($query) => $query->where('tenant_id', $tenant));
        foreach ($categoryQuery->with('translations')->lazyById(200) as $category) {
            if (! in_array(false, FaqContent::translationStatus($category), true)) {
                continue;
            }

            $action = $category->is_general ? 'restore the default General category name' : 'unpublish incomplete translations';
            $this->line("Category {$category->id} (tenant {$category->tenant_id}): {$action}");
            $categoryCount++;
            if ($apply) {
                DB::transaction(function () use ($category, $categories): void {
                    $locked = $categories->lockForWrite($category->id, (int) $category->tenant_id);
                    if ($locked->is_general) {
                        $categories->generalForTenant((int) $locked->tenant_id);
                    } elseif (in_array(false, FaqContent::translationStatus($locked), true)) {
                        $locked->update(['is_active' => 0]);
                    }
                });
            }
        }

        $faqQuery = Faq::withoutGlobalScopes()
            ->when($tenant !== null, fn ($query) => $query->where('tenant_id', $tenant));
        foreach ($faqQuery->with('translations')->lazyById(200) as $faq) {
            $changes = $this->changes($faq);
            if ($changes === []) {
                continue;
            }

            $actions = implode(', ', array_keys($changes));
            $this->line("FAQ {$faq->id} (tenant {$faq->tenant_id}): {$actions}");
            $faqCount++;
            if ($apply) {
                DB::transaction(function () use ($faq, $categories): void {
                    $locked = Faq::withoutGlobalScopes()->whereKey($faq->id)
                        ->where('tenant_id', $faq->tenant_id)->lockForUpdate()->first();
                    if ($locked === null) {
                        return;
                    }
                    $changes = $this->changes($locked);
                    if (($changes['faq_category_id'] ?? null) === 'general') {
                        $changes['faq_category_id'] = $categories->generalForTenant((int) $locked->tenant_id)->id;
                    }
                    if ($changes !== []) {
                        $locked->update($changes);
                    }
                });
            }
        }

        $mode = $apply ? 'Apply' : 'Dry run';
        $this->info("{$mode}: {$faqCount} FAQs and {$categoryCount} categories identified.");

        return self::SUCCESS;
    }

    private function changes(Faq $faq): array
    {
        $changes = [];
        if ($faq->is_active && in_array(false, FaqContent::translationStatus($faq), true)) {
            $changes['is_active'] = 0;
        }
        $categoryMatches = $faq->faq_category_id !== null && DB::table('faq_categories')
            ->where('id', $faq->faq_category_id)->where('tenant_id', $faq->tenant_id)->exists();
        if (! $categoryMatches) {
            if ($changes['is_active'] ?? $faq->is_active) {
                $changes['faq_category_id'] = 'general';
            } elseif ($faq->faq_category_id !== null) {
                $changes['faq_category_id'] = null;
            }
        }

        return $changes;
    }
}
