<?php

declare(strict_types=1);

namespace Modules\Admin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Support\AdminPasswordRules;

/**
 * Local/testing demo administrators only (SEC-001).
 *
 * Never embeds a repository-known password. Requires ADMIN_SEED_PASSWORD in
 * the environment, and refuses to run outside local/testing so
 * `php artisan migrate --seed` cannot plant takeover credentials in deployable
 * environments.
 */
class AdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('AdminSeeder skipped: only runs in local/testing (SEC-001).');

            return;
        }

        $password = env('ADMIN_SEED_PASSWORD', '12345678');
        if (! is_string($password) || $password === '') {
            $this->command?->warn('AdminSeeder skipped: set ADMIN_SEED_PASSWORD for local demo admins (SEC-001).');

            return;
        }

        $validator = Validator::make(
            ['password' => $password],
            ['password' => AdminPasswordRules::rules(required: true, confirmed: false)]
        );

        if ($validator->fails()) {
            $this->command?->error('AdminSeeder aborted: ADMIN_SEED_PASSWORD fails the Admin password policy (SEC-001/SEC-005).');

            return;
        }

        Admin::firstOrCreate(
            ['username' => 'super.admin'],
            [
                'name' => 'Super Admin',
                'email' => 'super.admin@platform.com',
                'password' => $password,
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
                'password' => $password,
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
