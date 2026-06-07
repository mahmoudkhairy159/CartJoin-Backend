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
        Role::create([
            'en' => [
                'name' => 'Super Admin',
                'description' => 'Administrator role',
            ],
            'ar' => [
                'name' => 'مدير عام',
                'description' => 'دور المسؤول',
            ],
            'permission_type' => 'all',
            'can_control_any_contract' => 1,
        ]);



        Role::create([
            'en' => [
                'name' => 'Supervisor',
                'description' => 'Supervisor role',
            ],
            'ar' => [
                'name' => 'مشرف',
                'description' => 'دور المشرف',
            ],
            'permission_type' => 'all',
            'can_control_any_contract' => 0,
        ]);

        $this->seedStatistics('RolesSeeder', [
            'Rows in roles' => Role::count(),
        ]);
    }
}
