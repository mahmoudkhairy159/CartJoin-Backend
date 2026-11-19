<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rotateNotice();
    }

    public function down(): void
    {
        // Restore the previous notice with a fresh version so old grants stay invalid.
        $this->rotateNotice();
    }

    private function rotateNotice(): void
    {
        DB::transaction(function (): void {
            DB::table('shopping_measurement_policies')->select(['id', 'tenant_id'])
                ->where('enabled', 1)->chunkById(100, function ($policies): void {
                    foreach ($policies as $candidate) {
                        DB::table('tenants')->where('id', $candidate->tenant_id)->lockForUpdate()->first();
                        $policy = DB::table('shopping_measurement_policies')->where('id', $candidate->id)->lockForUpdate()->first();
                        if (! $policy || ! $policy->enabled) {
                            continue;
                        }
                        $version = (int) $policy->notice_version + 1;
                        $now = now()->utc()->format('Y-m-d H:i:s.u');
                        DB::table('shopping_measurement_policies')->where('id', $policy->id)
                            ->update(['notice_version' => $version, 'updated_at' => $now]);
                        DB::table('shopping_measurement_policy_changes')->insert([
                            'tenant_id' => $policy->tenant_id,
                            'notice_version' => $version,
                            'enabled' => 1,
                            'occurred_at' => $now,
                        ]);
                    }
                });
        });
    }
};
