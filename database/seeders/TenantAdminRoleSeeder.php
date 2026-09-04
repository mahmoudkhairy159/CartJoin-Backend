<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Root orchestrator facade — delegates to the module leaf seeder so
 * DatabaseSeeder only references Database\Seeders\*.
 */
class TenantAdminRoleSeeder extends \Modules\TenantAdmin\Database\Seeders\TenantAdminRoleSeeder
{
}
