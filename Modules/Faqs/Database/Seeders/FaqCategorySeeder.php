<?php

declare(strict_types=1);

namespace Modules\Faqs\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds realistic FAQ categories for every demo tenant (EN + AR).
 *
 * Categories mirror common storefront help topics for a multitenant
 * ecommerce marketplace. Idempotent by (tenant_id, en.slug).
 * Requires TenantSeeder.
 */
class FaqCategorySeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id', 'code']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('FaqCategorySeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;

        foreach ($tenants as $tenant) {
            foreach ($this->categoryDefinitions() as $definition) {
                $category = FaqCategory::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('slug', $definition['slug']);
                    })
                    ->first();

                $existed = $category !== null;

                if ($category === null) {
                    $category = new FaqCategory;
                    $category->tenant_id = $tenant->id;
                }

                $category->sort_order = $definition['sort_order'];
                $category->is_active = $definition['is_active'];

                $category->translateOrNew('en')->name = $definition['name:en'];
                $category->translateOrNew('en')->slug = $definition['slug'];
                $category->translateOrNew('ar')->name = $definition['name:ar'];
                $category->translateOrNew('ar')->slug = $definition['slug'].'-ar';
                $category->save();

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('FaqCategorySeeder', [
            'Tenants seeded' => $tenants->count(),
            'Categories created' => $created,
            'Categories updated' => $updated,
            'Categories in database' => FaqCategory::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array{
     *     slug: string,
     *     sort_order: int,
     *     is_active: int,
     *     name:en: string,
     *     name:ar: string
     * }>
     */
    private function categoryDefinitions(): array
    {
        return [
            [
                'slug' => 'orders-shipping',
                'sort_order' => 1,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Orders & Shipping',
                'name:ar' => 'الطلبات والشحن',
            ],
            [
                'slug' => 'payments-refunds',
                'sort_order' => 2,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Payments & Refunds',
                'name:ar' => 'المدفوعات والاسترداد',
            ],
            [
                'slug' => 'returns-exchanges',
                'sort_order' => 3,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Returns & Exchanges',
                'name:ar' => 'المرتجعات والاستبدال',
            ],
            [
                'slug' => 'account-security',
                'sort_order' => 4,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Account & Security',
                'name:ar' => 'الحساب والأمان',
            ],
            [
                'slug' => 'products-vendors',
                'sort_order' => 5,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Products & Vendors',
                'name:ar' => 'المنتجات والبائعون',
            ],
            [
                'slug' => 'promotions-loyalty',
                'sort_order' => 6,
                'is_active' => FaqCategory::IS_ACTIVE,
                'name:en' => 'Promotions & Loyalty',
                'name:ar' => 'العروض وبرامج الولاء',
            ],
            [
                'slug' => 'gift-cards-wallets',
                'sort_order' => 7,
                'is_active' => FaqCategory::IS_INACTIVE,
                'name:en' => 'Gift Cards & Store Credit',
                'name:ar' => 'بطاقات الهدايا ورصيد المتجر',
            ],
        ];
    }
}
