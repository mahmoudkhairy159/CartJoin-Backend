<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'phone_verified_at')) {
                $table->timestampTz('phone_verified_at')->nullable()->after('verified_at');
            }
            if (! Schema::hasColumn('users', 'pending_phone')) {
                $table->string('pending_phone')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'pending_phone_requested_at')) {
                $table->timestampTz('pending_phone_requested_at')->nullable()->after('pending_phone');
            }
            if (! Schema::hasColumn('users', 'normalized_phone')) {
                $table->string('normalized_phone', 14)->nullable()->after('phone');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'normalized_phone')) {
                $table->unique('normalized_phone', 'users_normalized_phone_unique');
            }
        });

        $users = DB::table('users')
            ->select(['id', 'phone', 'pending_phone', 'verified_at'])
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            $normalizedPhone = $this->normalizeEgyptPhone($user->phone);
            $normalizedPendingPhone = $this->normalizeEgyptPhone($user->pending_phone);

            $updatePayload = [];

            if ($normalizedPhone !== null) {
                $alreadyTaken = DB::table('users')
                    ->where('id', '!=', $user->id)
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

            if ($user->verified_at !== null) {
                $updatePayload['phone_verified_at'] = $user->verified_at;
            }

            if ($updatePayload !== []) {
                DB::table('users')->where('id', $user->id)->update($updatePayload);
            }
        }

        Schema::table('o_t_ps', function (Blueprint $table) {
            if (! Schema::hasColumn('o_t_ps', 'purpose')) {
                $table->string('purpose', 50)->nullable()->after('otp');
            }
            if (! Schema::hasColumn('o_t_ps', 'target_phone')) {
                $table->string('target_phone', 32)->nullable()->after('purpose');
            }
            if (! Schema::hasColumn('o_t_ps', 'attempts')) {
                $table->unsignedSmallInteger('attempts')->default(0)->after('target_phone');
            }
            if (! Schema::hasColumn('o_t_ps', 'max_attempts')) {
                $table->unsignedSmallInteger('max_attempts')->default(5)->after('attempts');
            }
            if (! Schema::hasColumn('o_t_ps', 'consumed_at')) {
                $table->timestamp('consumed_at')->nullable()->after('expires_at');
            }
        });

        DB::table('o_t_ps')->whereNull('purpose')->update(['purpose' => 'existing']);

        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->index(['user_id', 'purpose', 'target_phone', 'expires_at'], 'user_otps_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::table('o_t_ps', function (Blueprint $table) {
            if (Schema::hasColumn('o_t_ps', 'purpose')) {
                $table->dropIndex('user_otps_lookup_idx');
                $table->dropColumn(['purpose', 'target_phone', 'attempts', 'max_attempts', 'consumed_at']);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'normalized_phone')) {
                $table->dropUnique('users_normalized_phone_unique');
                $table->dropColumn('normalized_phone');
            }
            if (Schema::hasColumn('users', 'pending_phone_requested_at')) {
                $table->dropColumn('pending_phone_requested_at');
            }
            if (Schema::hasColumn('users', 'pending_phone')) {
                $table->dropColumn('pending_phone');
            }
            if (Schema::hasColumn('users', 'phone_verified_at')) {
                $table->dropColumn('phone_verified_at');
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
