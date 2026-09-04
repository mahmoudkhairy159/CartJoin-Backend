<?php

declare(strict_types=1);

namespace Modules\Admin\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Support\AdminPasswordRules;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;

class AdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = 'Mky@123456';

        $validator = Validator::make(
            ['password' => $password],
            ['password' => AdminPasswordRules::rules(required: true, confirmed: false)]
        );

        if ($validator->fails()) {
            $this->command?->error('AdminSeeder aborted: ADMIN_SEED_PASSWORD fails the Admin password policy (SEC-001/SEC-005).');

            return;
        }

        $superAdminRoleId = Role::query()->whereTranslation('name', 'Super Admin', 'en')->value('id');
        $supervisorRoleId = Role::query()->whereTranslation('name', 'Supervisor', 'en')->value('id');

        if ($superAdminRoleId === null || $supervisorRoleId === null) {
            throw new \RuntimeException('AdminSeeder requires the Super Admin and Supervisor roles.');
        }

        Admin::firstOrCreate(
            ['username' => 'super.admin'],
            [
                'name' => 'Super Admin',
                'email' => 'super.admin@platform.com',
                'password' => $password,
                'phone' => '+201099900001',
                'is_active' => 1,
                'role_id' => $superAdminRoleId,
            ]
        );
        Admin::firstOrCreate(
            ['username' => 'supervisor'],
            [
                'name' => 'Supervisor',
                'email' => 'supervisor@platform.com',
                'password' => $password,
                'phone' => '+201025323206',
                'is_active' => 1,
                'role_id' => $supervisorRoleId,
            ]
        );

        $egyptAdmins = 0;

        foreach (EgyptEcommerceCorporates::all() as $i => $corp) {
            $username = 'eg.'.Str::slug($corp['slug'], '.');
            $roleId = $corp['platform_admin_role'] === 'supervisor'
                ? $supervisorRoleId
                : $superAdminRoleId;

            Admin::firstOrCreate(
                ['username' => $username],
                [
                    'name' => $corp['platform_admin_name'],
                    'email' => $username.'@platform-egypt.seed.test',
                    'password' => $password,
                    'phone' => EgyptEcommerceCorporates::seedPhone($i + 4, 31),
                    'is_active' => 1,
                    'role_id' => $roleId,
                ]
            );

            $egyptAdmins++;
        }

        $this->seedStatistics('AdminSeeder', [
            'Legacy admins' => 2,
            'Egypt platform admins' => $egyptAdmins,
            'Admin users in database' => Admin::count(),
        ]);
    }
}
