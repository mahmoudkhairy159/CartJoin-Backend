<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            if (! Schema::hasColumn('drivers', 'pending_phone')) {
                $table->string('pending_phone')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('drivers', 'pending_phone_requested_at')) {
                $table->timestampTz('pending_phone_requested_at')->nullable()->after('pending_phone');
            }
            if (! Schema::hasColumn('drivers', 'normalized_phone')) {
                $table->string('normalized_phone', 14)->nullable()->after('phone');
            }
        });

        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'normalized_phone')) {
                $table->unique('normalized_phone', 'drivers_normalized_phone_unique');
            }
        });

        $drivers = DB::table('drivers')
            ->select(['id', 'phone', 'pending_phone'])
            ->orderBy('id')
            ->get();

        foreach ($drivers as $driver) {
            $normalizedPhone = $this->normalizeEgyptPhone($driver->phone);
            $normalizedPendingPhone = $this->normalizeEgyptPhone($driver->pending_phone);

            $updatePayload = [];

            if ($normalizedPhone !== null) {
                $alreadyTaken = DB::table('drivers')
                    ->where('id', '!=', $driver->id)
                    ->where('normalized_phone', $normalizedPhone)
                    ->exists();

                if (! $alreadyTaken) {
                    $updatePayload['normalized_phone'] = $normalizedPhone;
                    $updatePayload['phone'] = $normalizedPhone;
                }
            }

            if ($normalizedPendingPhone !== null) {
                $updatePayload['pending_phone'] = $normalizedPendingPhone;
            }

            if ($updatePayload !== []) {
                DB::table('drivers')->where('id', $driver->id)->update($updatePayload);
            }
        }

        Schema::table('driver_o_t_ps', function (Blueprint $table) {
            if (! Schema::hasColumn('driver_o_t_ps', 'purpose')) {
                $table->string('purpose', 50)->nullable()->after('otp');
            }
            if (! Schema::hasColumn('driver_o_t_ps', 'target_phone')) {
                $table->string('target_phone', 32)->nullable()->after('purpose');
            }
            if (! Schema::hasColumn('driver_o_t_ps', 'attempts')) {
                $table->unsignedSmallInteger('attempts')->default(0)->after('target_phone');
            }
            if (! Schema::hasColumn('driver_o_t_ps', 'max_attempts')) {
                $table->unsignedSmallInteger('max_attempts')->default(5)->after('attempts');
            }
            if (! Schema::hasColumn('driver_o_t_ps', 'consumed_at')) {
                $table->timestamp('consumed_at')->nullable()->after('expires_at');
            }
        });

        DB::table('driver_o_t_ps')->whereNull('purpose')->update(['purpose' => 'legacy']);

        Schema::table('driver_o_t_ps', function (Blueprint $table) {
            $table->index(['driver_id', 'purpose', 'target_phone', 'expires_at'], 'driver_otps_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::table('driver_o_t_ps', function (Blueprint $table) {
            if (Schema::hasColumn('driver_o_t_ps', 'purpose')) {
                $table->dropIndex('driver_otps_lookup_idx');
                $table->dropColumn(['purpose', 'target_phone', 'attempts', 'max_attempts', 'consumed_at']);
            }
        });

        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'normalized_phone')) {
                $table->dropUnique('drivers_normalized_phone_unique');
                $table->dropColumn('normalized_phone');
            }
            if (Schema::hasColumn('drivers', 'pending_phone_requested_at')) {
                $table->dropColumn('pending_phone_requested_at');
            }
            if (Schema::hasColumn('drivers', 'pending_phone')) {
                $table->dropColumn('pending_phone');
            }
        });
    }

    private function normalizeEgyptPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        $value = preg_replace('/\s+/', '', trim($phone));
        $value = ltrim($value, '+');

        if (str_starts_with($value, '0')) {
            $value = '2'.$value;
        }

        if (! preg_match('/^20\d{10}$/', $value)) {
            return null;
        }

        return $value;
    }
};
