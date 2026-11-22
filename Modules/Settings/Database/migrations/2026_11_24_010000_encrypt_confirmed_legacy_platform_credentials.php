<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $row = DB::table('platform_settings')
                ->where('key', 'payment_provider_shared_secret')
                ->where('is_encrypted', 0)
                ->lockForUpdate()
                ->first();

            if ($row === null || $row->value === null || $row->value === '') {
                return;
            }

            $decoded = base64_decode($row->value, true);
            $envelope = $decoded === false ? null : json_decode($decoded, true);

            // Explicit plaintext metadata is the migration signal. Retain
            // existing encryption envelopes, including any using an old key.
            $value = is_array($envelope) && isset($envelope['iv'], $envelope['value'], $envelope['mac'])
                ? $row->value
                : Crypt::encryptString($row->value);

            DB::table('platform_settings')->where('id', $row->id)->update([
                'is_encrypted' => 1,
                'value' => $value,
            ]);
        });
    }

    public function down(): void
    {
        // Rolling back code must not persist credentials as plaintext again.
    }
};
