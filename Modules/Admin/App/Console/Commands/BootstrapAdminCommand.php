<?php

declare(strict_types=1);

namespace Modules\Admin\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Support\AdminPasswordRules;

/**
 * SEC-001: production-safe first-administrator provisioning.
 *
 * Never embeds credentials in source. Requires an explicit password (argument
 * or interactive prompt) that passes the canonical Admin password policy, and
 * refuses to run when a usable privileged administrator already exists.
 */
final class BootstrapAdminCommand extends Command
{
    protected $signature = 'admin:bootstrap
        {email : Email for the first platform administrator}
        {--name=Super Admin : Display name}
        {--username= : Username (defaults to the email local-part)}
        {--phone= : E.164 phone (+digits); optional}
        {--password= : One-time password (prompted when omitted; never logged)}';

    protected $description = 'Provision the first fully-privileged platform administrator (SEC-001).';

    public function handle(): int
    {
        if ($this->activePrivilegedAdminExists()) {
            $this->error('A fully-privileged active administrator already exists. Refusing to bootstrap.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));
        $username = trim((string) ($this->option('username') ?: explode('@', $email)[0]));
        $phone = trim((string) ($this->option('phone') ?: ''));
        $password = (string) ($this->option('password') ?: '');

        if ($password === '') {
            $password = (string) $this->secret('Password (min 8; upper, lower, digit, special)');
            $confirm = (string) $this->secret('Confirm password');
            if ($password !== $confirm) {
                $this->error('Password confirmation does not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            [
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'password' => $password,
            ],
            [
                'name' => ['required', 'string', 'min:6', 'max:256'],
                'username' => ['required', 'string', 'min:6', 'max:256', 'unique:admins,username'],
                'email' => ['required', 'email', 'max:255', 'unique:admins,email'],
                'phone' => ['nullable', 'regex:/^\+\d{10,15}$/', 'unique:admins,phone'],
                'password' => AdminPasswordRules::rules(required: true, confirmed: false),
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::query()->find(Role::SUPER_ADMIN_ID);
        if ($role === null) {
            $role = Role::create([
                'permission_type' => 'all',
                'en' => ['name' => 'Super Admin', 'description' => 'Administrator role'],
                'ar' => ['name' => 'مدير عام', 'description' => 'دور المسؤول'],
            ]);
        }

        Admin::create([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
            'password' => $password,
            'role_id' => $role->id,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->info('Privileged administrator created. Rotate the password after first login.');

        return self::SUCCESS;
    }

    private function activePrivilegedAdminExists(): bool
    {
        return Admin::query()
            ->where('is_active', 1)
            ->where(function ($query): void {
                $query->where('blocked', 0)->orWhereNull('blocked');
            })
            ->whereHas('role', function ($query): void {
                $query->where('permission_type', 1);
            })
            ->exists();
    }
}
