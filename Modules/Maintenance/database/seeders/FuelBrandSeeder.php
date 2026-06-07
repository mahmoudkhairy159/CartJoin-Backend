<?php

namespace Modules\Maintenance\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Maintenance\App\Models\FuelBrand;

class FuelBrandSeeder extends Seeder
{
    use ReportsSeederStatistics;

    protected array $fuelBrands = [
        [
            'en' => [
                'title' => 'Shell',
                'description' => 'Shell is a global group of energy and petrochemical companies with operations in more than 70 countries.',
            ],
            'ar' => [
                'title' => 'شل',
                'description' => 'شل هي مجموعة عالمية من شركات الطاقة والبتروكيماويات تعمل في أكثر من 70 دولة.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'BP',
                'description' => 'BP is one of the world\'s leading integrated oil and gas companies, providing customers with fuel for transportation, energy for heat and light, and petrochemicals products.',
            ],
            'ar' => [
                'title' => 'بي بي',
                'description' => 'بي بي هي واحدة من أكبر شركات النفط والغاز المتكاملة في العالم، وتقدم للعملاء وقود للنقل وطاقة للتدفئة والإضاءة ومنتجات بتروكيماوية.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'Total',
                'description' => 'Total is a major energy company that produces and markets fuels, natural gas and low-carbon electricity.',
            ],
            'ar' => [
                'title' => 'توتال',
                'description' => 'توتال هي شركة طاقة كبرى تنتج وتسوق الوقود والغاز الطبيعي والكهرباء منخفضة الكربون.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'ExxonMobil',
                'description' => 'ExxonMobil is one of the largest publicly traded international oil and gas companies.',
            ],
            'ar' => [
                'title' => 'إكسون موبيل',
                'description' => 'إكسون موبيل هي واحدة من أكبر شركات النفط والغاز الدولية المتداولة علناً.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'Chevron',
                'description' => 'Chevron is one of the world\'s leading integrated energy companies, with subsidiaries that conduct business worldwide.',
            ],
            'ar' => [
                'title' => 'شيفرون',
                'description' => 'شيفرون هي واحدة من أكبر شركات الطاقة المتكاملة في العالم، مع فروع تجري أعمالها في جميع أنحاء العالم.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'Eni',
                'description' => 'Eni is an Italian multinational oil and gas company, one of the global supermajors.',
            ],
            'ar' => [
                'title' => 'إيني',
                'description' => 'إيني هي شركة نفط وغاز إيطالية متعددة الجنسيات، واحدة من الشركات العملاقة العالمية.',
            ],
            'status' => true,
        ],
        [
            'en' => [
                'title' => 'Sinopec',
                'description' => 'Sinopec is one of the largest petroleum and petrochemical enterprise groups in China.',
            ],
            'ar' => [
                'title' => 'سينوبك',
                'description' => 'سينوبك هي واحدة من أكبر مجموعات الشركات البترولية والبتروكيماوية في الصين.',
            ],
            'status' => false,
        ],
        [
            'en' => [
                'title' => 'PetroChina',
                'description' => 'PetroChina is the listed arm of state-owned China National Petroleum Corporation, and is one of the largest oil companies in the world.',
            ],
            'ar' => [
                'title' => 'بتروتشاينا',
                'description' => 'بتروتشاينا هي الذراع المدرجة للشركة الوطنية الصينية للنفط المملوكة للدولة، وهي واحدة من أكبر شركات النفط في العالم.',
            ],
            'status' => false,
        ],
    ];

    public function run()
    {
        // Delete translations first to avoid foreign key issues,
        // then fuel brands. This mimics cascade delete.
        DB::table('fuel_brand_translations')->delete();
        DB::table('fuel_brands')->delete();

        foreach ($this->fuelBrands as $brandData) {
            $createdAt = now()->subDays(random_int(0, 100));
            $updatedAt = now();

            // Create the fuel brand
            $fuelBrand = FuelBrand::create([
                'status' => $brandData['status'],
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            // Insert translations for English
            DB::table('fuel_brand_translations')->insert([
                'fuel_brand_id' => $fuelBrand->id,
                'locale' => 'en',
                'title' => $brandData['en']['title'],
                'description' => $brandData['en']['description'],
               
            ]);

            // Insert translations for Arabic
            DB::table('fuel_brand_translations')->insert([
                'fuel_brand_id' => $fuelBrand->id,
                'locale' => 'ar',
                'title' => $brandData['ar']['title'],
                'description' => $brandData['ar']['description'],
            ]);
        }

        $this->seedStatistics('FuelBrandSeeder', [
            'Brand definitions seeded' => count($this->fuelBrands),
            'Rows in fuel_brands' => FuelBrand::count(),
        ]);
    }
}

