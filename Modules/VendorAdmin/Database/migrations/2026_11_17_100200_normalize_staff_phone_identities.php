<?php

declare(strict_types=1);

use App\Support\PhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $changes = [];
        // Detect collisions before changing any identity; never choose an arbitrary account.
        foreach (['admins', 'tenant_admins', 'vendor_admins'] as $table) {
            $seen = [];
            foreach (DB::table($table)->whereNotNull('phone')->orderBy('id')->get() as $actor) {
                $phone = PhoneNormalizer::normalizePhone($actor->phone);
                if ($phone === null) {
                    continue;
                }
                $scope = $table === 'tenant_admins' ? $actor->tenant_id.':' : '';
                $key = $scope.$phone;
                if (isset($seen[$key])) {
                    throw new RuntimeException("Resolve duplicate phone identities in {$table}, IDs {$seen[$key]} and {$actor->id}, before migrating.");
                }
                $seen[$key] = $actor->id;
                $changes[] = [$table, $actor->id, $phone];
            }
        }
        DB::transaction(function () use ($changes): void {
            foreach ($changes as [$table, $id, $phone]) {
                DB::table($table)->where('id', $id)->update(['phone' => $phone]);
            }
        });
    }

    public function down(): void
    {
        // Formatting normalization is retained; identity values and uniqueness stay valid.
    }
};
