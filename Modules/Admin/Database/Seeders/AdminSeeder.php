<?php

namespace Modules\Admin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Admin;

class AdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
      
        Admin::firstOrCreate(
            ['username' => 'super.admin'],
            [
                'name' => 'Super Admin',
                'email' => 'super.admin@platform.com',
                'password' => '12345678',
                'phone' => '+201099900001',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );
        Admin::firstOrCreate(
            ['username' => 'supervisor'],
            [
                'name' => 'Supervisor',
                'email' => 'supervisor@platform.com',
                'password' => '12345678',
                'phone' => '+201025323206',
                'is_active' => 1,
                'role_id' => 2,
            ]
        );
      

        $this->seedStatistics('AdminSeeder', [
            'Admin users in database' => Admin::count(),
        ]);
    }
}
