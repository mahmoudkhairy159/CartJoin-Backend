<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Database\Support\NormalizeEnumColumn;

return new class extends Migration
{
    // Freeze historical spellings and storage codes independently of application enums.
    private const STATUSES = [
        'upload_sessions' => [1 => 'open', 'committed', 'rolled_back', 'expired'],
        'import_jobs' => [1 => 'queued', 'previewing', 'processing', 'completed', 'failed', 'cancelled'],
        'export_jobs' => [1 => 'queued', 'processing', 'completed', 'failed', 'expired'],
    ];

    public function up(): void
    {
        foreach (self::STATUSES as $table => $names) {
            NormalizeEnumColumn::convert($table, 'status', $names, true);
        }
    }

    public function down(): void
    {
        foreach (self::STATUSES as $table => $names) {
            NormalizeEnumColumn::convert($table, 'status', $names, false);
        }
    }
};
