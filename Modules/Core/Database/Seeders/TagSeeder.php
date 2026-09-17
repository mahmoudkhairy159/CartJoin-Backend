<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\App\Models\Tag;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;

class TagSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tags = [
            ['name' => 'Technology'],
            ['name' => 'Science'],
            ['name' => 'Health'],
            ['name' => 'Education'],
            ['name' => 'Business'],
            ['name' => 'Finance'],
            ['name' => 'Politics'],
            ['name' => 'Environment'],
            ['name' => 'Sports'],
            ['name' => 'Entertainment'],
            ['name' => 'Travel'],
            ['name' => 'Lifestyle'],
            ['name' => 'Food'],
            ['name' => 'Fashion'],
            ['name' => 'Art'],
            ['name' => 'Music'],
            ['name' => 'Movies'],
            ['name' => 'Literature'],
            ['name' => 'Photography'],
            ['name' => 'History'],
            ['name' => 'Philosophy'],
            ['name' => 'Psychology'],
            ['name' => 'Sociology'],
            ['name' => 'Law'],
            ['name' => 'Culture'],
            ['name' => 'Religion'],
            ['name' => 'Spirituality'],
            ['name' => 'Self-Help'],
            ['name' => 'Personal Development'],
            ['name' => 'Motivation'],
            ['name' => 'Productivity'],
            ['name' => 'Fitness'],
            ['name' => 'Nutrition'],
            ['name' => 'Parenting'],
            ['name' => 'Relationships'],
            ['name' => 'Career'],
            ['name' => 'Marketing'],
            ['name' => 'Advertising'],
            ['name' => 'Sales'],
            ['name' => 'Customer Service'],
            ['name' => 'E-commerce'],
            ['name' => 'Real Estate'],
            ['name' => 'Investing'],
            ['name' => 'Startups'],
            ['name' => 'Entrepreneurship'],
            ['name' => 'Leadership'],
            ['name' => 'Management'],
            ['name' => 'Innovation'],
            ['name' => 'Technology Trends'],
        ];

        foreach ($tags as $tag) {
            Tag::firstOrCreate(['name' => $tag['name']]);
        }

        $this->seedStatistics('TagSeeder', [
            'Definitions in seeder' => count($tags),
            'Rows in tags' => Tag::count(),
        ]);
    }
}
