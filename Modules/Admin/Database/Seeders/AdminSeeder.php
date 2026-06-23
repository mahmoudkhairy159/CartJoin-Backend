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
            ['username' => 'mahmoud.khairy'],
            [
                'name' => 'Mahmoud Khairy',
                'email' => 'mahmoud.khairy@mentmena.com',
                'password' => '12345678',
                'phone' => '+201117507344',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );
        Admin::firstOrCreate(
            ['username' => 'super.admin'],
            [
                'name' => 'Super Admin',
                'email' => 'super.admin@mentmena.com',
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
                'email' => 'supervisor@mentmena.com',
                'password' => '12345678',
                'phone' => '+201025323206',
                'is_active' => 1,
                'role_id' => 2,
            ]
        );
        Admin::firstOrCreate(
            ['username' => 'y.khalil'],
            [
                'name' => 'Yousef Khalil',
                'email' => 'y.khalil@mentmena.com',
                'password' => '12345678',
                'phone' => '+201117507354',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );

        Admin::firstOrCreate(
            ['username' => 'ahmed.nouby'],
            [
                'name' => 'Ahmed Nouby',
                'email' => 'ahmed.nouby@mentmena.com',
                'password' => '12345678',
                'phone' => '+201019910002',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );

        Admin::firstOrCreate(
            ['username' => 'ahmed.eissa'],
            [
                'name' => 'Ahmed Eissa',
                'email' => 'ahmed.eissa@mentmena.com',
                'password' => '12345678',
                'phone' => '+201025323205',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );

        Admin::firstOrCreate(
            ['username' => 'd7om'],
            [
                'name' => 'd7om',
                'email' => 'hello@d7om.dev',
                'password' => '12345678',
                'phone' => '+2010253232005',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );

        Admin::firstOrCreate(
            ['username' => 'test.admin'],
            [
                'name' => 'Platform Admin',
                'email' => 'test.admin@mentmena.com',
                'password' => 'Alouf@12345',
                'phone' => '+201099900003',
                'is_active' => 1,
                'role_id' => 1,
            ]
        );

        $this->seedStatistics('AdminSeeder', [
            'Admin users in database' => Admin::count(),
        ]);
    }
}
