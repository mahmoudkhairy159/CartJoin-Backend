<?php

namespace Modules\Admin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Role;

class RolesSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::firstOrCreate(
            ['permission_type' => 'all'],
            [
                'en' => ['name' => 'Super Admin', 'description' => 'Administrator role'],
                'ar' => ['name' => 'مدير عام', 'description' => 'دور المسؤول'],
            ]
        );

        Role::firstOrCreate(
            ['permission_type' => 'all'],
            [
                'en' => ['name' => 'Supervisor', 'description' => 'Supervisor role'],
                'ar' => ['name' => 'مشرف', 'description' => 'دور المشرف'],
            ]
        );

        $this->seedStatistics('RolesSeeder', [
            'Rows in roles' => Role::count(),
        ]);
    }
}
