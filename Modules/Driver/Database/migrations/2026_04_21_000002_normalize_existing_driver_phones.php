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
        Schema::table('drivers', function (Blueprint $table) {
            if (! Schema::hasColumn('drivers', 'must_change_password')) {
                $table->boolean('must_change_password')
                    ->default(false)
                    ->after('password')
                    ->index();
            }
        });

        $drivers = DB::table('drivers')
            ->select(['id', 'phone', 'pending_phone'])
            ->orderBy('id')
            ->get();

        foreach ($drivers as $driver) {
            $normalizedPhone = PhoneNormalizer::normalizePhone($driver->phone);
            $normalizedPendingPhone = PhoneNormalizer::normalizePhone($driver->pending_phone);

            $updatePayload = [];

            if ($normalizedPhone !== null) {
                $duplicateExists = DB::table('drivers')
                    ->where('id', '!=', $driver->id)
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
                DB::table('drivers')->where('id', $driver->id)->update($updatePayload);
            }
        }
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'must_change_password')) {
                $table->dropIndex(['must_change_password']);
                $table->dropColumn('must_change_password');
            }
        });

        // Irreversible data normalization.
    }
};
