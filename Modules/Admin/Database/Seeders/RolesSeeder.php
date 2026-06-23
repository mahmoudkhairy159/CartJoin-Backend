<?php

namespace Modules\Admin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Role;

class RolesSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! DB::table('role_translations')->where('locale', 'en')->where('name', 'Super Admin')->exists()) {
            Role::create([
                'permission_type' => 'all',
                'en' => ['name' => 'Super Admin', 'description' => 'Administrator role'],
                'ar' => ['name' => 'مدير عام', 'description' => 'دور المسؤول'],
            ]);
        }

        if (! DB::table('role_translations')->where('locale', 'en')->where('name', 'Supervisor')->exists()) {
            Role::create([
                'permission_type' => 'all',
                'en' => ['name' => 'Supervisor', 'description' => 'Supervisor role'],
                'ar' => ['name' => 'مشرف', 'description' => 'دور المشرف'],
            ]);
        }

        $this->seedStatistics('RolesSeeder', [
            'Rows in roles' => Role::count(),
        ]);
    }
}
