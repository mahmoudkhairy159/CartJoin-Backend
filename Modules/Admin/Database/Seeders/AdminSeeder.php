<?php

namespace Modules\Admin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;

class AdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     *
     * SEC-001: no privileged account created here may ship with a fixed,
     * repository-known password. Each account gets its own random one-time
     * password (overridable via env for local convenience), printed to the
     * console once and never persisted in source or logs.
     */
    public function run(): void
    {
        $this->createAdmin(
            username: 'super.admin',
            name: 'Super Admin',
            email: 'super.admin@platform.com',
            phone: '+201099900001',
            roleId: 1,
            envKey: 'ADMIN_SEED_SUPER_ADMIN_PASSWORD',
        );

        $this->createAdmin(
            username: 'supervisor',
            name: 'Supervisor',
            email: 'supervisor@platform.com',
            phone: '+201025323206',
            roleId: 2,
            envKey: 'ADMIN_SEED_SUPERVISOR_PASSWORD',
        );

        $this->seedStatistics('AdminSeeder', [
            'Admin users in database' => Admin::count(),
        ]);
    }

    private function createAdmin(
        string $username,
        string $name,
        string $email,
        string $phone,
        int $roleId,
        string $envKey,
    ): void {
        $admin = Admin::where('username', $username)->first();

        if ($admin) {
            return;
        }

        $password = env($envKey) ?: Str::password(16);

        Admin::create([
            'username' => $username,
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'phone' => $phone,
            'is_active' => 1,
            'role_id' => $roleId,
        ]);

        $this->command?->warn(
            "Created admin '{$username}' <{$email}> with one-time password: {$password} — ".
            'rotate immediately after first login. This value is not stored anywhere else.'
        );
    }
}
