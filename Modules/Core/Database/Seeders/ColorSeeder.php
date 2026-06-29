<?php

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Core\App\Models\Color;

class ColorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedColors();

        $this->seedStatistics('ColorSeeder', [
            'Rows in colors table' => Color::count(),
        ]);
    }

    /**
     * Seed the colors table with initial data
     */
    public function seedColors(): void
    {
        $colors = [
            [
                'title' => [
                    'en' => 'Red',
                    'ar' => 'أحمر',
                ],
                'code' => '#FF0000',
            ],
            [
                'title' => [
                    'en' => 'Blue',
                    'ar' => 'أزرق',
                ],
                'code' => '#0000FF',
            ],
            [
                'title' => [
                    'en' => 'Green',
                    'ar' => 'أخضر',
                ],
                'code' => '#00FF00',
            ],
            [
                'title' => [
                    'en' => 'Yellow',
                    'ar' => 'أصفر',
                ],
                'code' => '#FFFF00',
            ],
            [
                'title' => [
                    'en' => 'Black',
                    'ar' => 'أسود',
                ],
                'code' => '#000000',
            ],
            [
                'title' => [
                    'en' => 'White',
                    'ar' => 'أبيض',
                ],
                'code' => '#FFFFFF',
            ],
            [
                'title' => [
                    'en' => 'Purple',
                    'ar' => 'بنفسجي',
                ],
                'code' => '#800080',
            ],
            [
                'title' => [
                    'en' => 'Orange',
                    'ar' => 'برتقالي',
                ],
                'code' => '#FFA500',
            ],
            [
                'title' => [
                    'en' => 'Pink',
                    'ar' => 'وردي',
                ],
                'code' => '#FFC0CB',
            ],
            [
                'title' => [
                    'en' => 'Brown',
                    'ar' => 'بني',
                ],
                'code' => '#A52A2A',
            ],
            [
                'title' => [
                    'en' => 'Gray',
                    'ar' => 'رمادي',
                ],
                'code' => '#808080',
            ],
            [
                'title' => [
                    'en' => 'Gold',
                    'ar' => 'ذهبي',
                ],
                'code' => '#FFD700',
            ],
            [
                'title' => [
                    'en' => 'Silver',
                    'ar' => 'فضي',
                ],
                'code' => '#C0C0C0',
            ],
            [
                'title' => [
                    'en' => 'Beige',
                    'ar' => 'بيج',
                ],
                'code' => '#F5F5DC',
            ],
            [
                'title' => [
                    'en' => 'Navy',
                    'ar' => 'كحلي',
                ],
                'code' => '#000080',
            ],
            [
                'title' => [
                    'en' => 'Teal',
                    'ar' => 'فيروزي',
                ],
                'code' => '#008080',
            ],
            [
                'title' => [
                    'en' => 'Maroon',
                    'ar' => 'كستنائي',
                ],
                'code' => '#800000',
            ],
            [
                'title' => [
                    'en' => 'Olive',
                    'ar' => 'زيتوني',
                ],
                'code' => '#808000',
            ],
            [
                'title' => [
                    'en' => 'Cyan',
                    'ar' => 'سماوي',
                ],
                'code' => '#00FFFF',
            ],
            [
                'title' => [
                    'en' => 'Magenta',
                    'ar' => 'أرجواني',
                ],
                'code' => '#FF00FF',
            ],
            [
                'title' => [
                    'en' => 'Lime',
                    'ar' => 'ليموني',
                ],
                'code' => '#00FF00',
            ],
            [
                'title' => [
                    'en' => 'Indigo',
                    'ar' => 'نيلي',
                ],
                'code' => '#4B0082',
            ],
            [
                'title' => [
                    'en' => 'Burgundy',
                    'ar' => 'بورجوندي',
                ],
                'code' => '#800020',
            ],
            [
                'title' => [
                    'en' => 'Coral',
                    'ar' => 'مرجاني',
                ],
                'code' => '#FF7F50',
            ],
            [
                'title' => [
                    'en' => 'Turquoise',
                    'ar' => 'فيروزي',
                ],
                'code' => '#40E0D0',
            ],
            [
                'title' => [
                    'en' => 'Lavender',
                    'ar' => 'لافندر',
                ],
                'code' => '#E6E6FA',
            ],
            [
                'title' => [
                    'en' => 'Mint',
                    'ar' => 'نعناعي',
                ],
                'code' => '#98FF98',
            ],
            [
                'title' => [
                    'en' => 'Peach',
                    'ar' => 'خوخي',
                ],
                'code' => '#FFDAB9',
            ],
            [
                'title' => [
                    'en' => 'Ruby',
                    'ar' => 'روبي',
                ],
                'code' => '#E0115F',
            ],
        ];

        foreach ($colors as $color) {
            $colorModel = Color::create([
                'code' => $color['code'],
                'ar' => [
                    'title' => $color['title']['ar'],
                ],
                'en' => [
                    'title' => $color['title']['en'],
                ],
            ]);
        }
    }
}
