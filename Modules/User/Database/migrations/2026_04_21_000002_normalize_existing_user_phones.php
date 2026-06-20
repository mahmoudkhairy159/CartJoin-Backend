<?php

declare(strict_types=1);

use App\Support\PhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->unsignedTinyInteger('must_change_password')
                    ->default(0)
                    ->after('password')
                    ->index();
            }
        });

        $users = DB::table('users')
            ->select(['id', 'phone', 'pending_phone'])
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            $normalizedPhone = PhoneNormalizer::normalizePhone($user->phone);
            $normalizedPendingPhone = PhoneNormalizer::normalizePhone($user->pending_phone);

            $updatePayload = [];

            if ($normalizedPhone !== null) {
                $duplicateExists = DB::table('users')
                    ->where('id', '!=', $user->id)
                    ->where(function ($query) use ($normalizedPhone) {
                        $query->where('phone', $normalizedPhone)
                            ->orWhere('normalized_phone', $normalizedPhone);
                    })
                    ->exists();

                if (! $duplicateExists) {
                    $updatePayload['phone'] = $normalizedPhone;
                    $updatePayload['normalized_phone'] = $normalizedPhone;
                    $updatePayload['phone_verified_at'] = null;
                }
            }

            if ($normalizedPendingPhone !== null) {
                $updatePayload['pending_phone'] = $normalizedPendingPhone;
            }

            if ($updatePayload !== []) {
                DB::table('users')->where('id', $user->id)->update($updatePayload);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'must_change_password')) {
                $table->dropIndex(['must_change_password']);
                $table->dropColumn('must_change_password');
            }
        });

        // Irreversible data normalization.
    }
};
