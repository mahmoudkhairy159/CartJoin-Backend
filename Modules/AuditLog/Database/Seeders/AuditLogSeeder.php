<?php

declare(strict_types=1);

namespace Modules\AuditLog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Tenant\App\Models\Tenant;

/**
 * Sample audit trail rows for Egyptian demo tenants.
 */
class AuditLogSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('AuditLogSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $exists = AuditLog::query()
                ->where('log_name', 'seeder')
                ->where('description', 'Seeded Egyptian demo tenant bootstrap')
                ->where('properties->tenant_id', $tenant->id)
                ->exists();

            if ($exists) {
                continue;
            }

            AuditLog::query()->create([
                'tenant_id' => $tenant->id,
                'log_name' => 'seeder',
                'description' => 'Seeded Egyptian demo tenant bootstrap',
                'subject_type' => Tenant::class,
                'subject_id' => $tenant->id,
                'event' => 'seeded',
                'properties' => [
                    'tenant_id' => $tenant->id,
                    'region' => 'EG',
                    'timezone' => 'Africa/Cairo',
                ],
                'batch_uuid' => (string) Str::uuid(),
                'created_at' => $this->seedNow(),
                'updated_at' => $this->seedNow(),
            ]);

            $created++;
        }

        $this->seedStatistics('AuditLogSeeder', [
            'Audit rows created' => $created,
        ]);
    }
}
