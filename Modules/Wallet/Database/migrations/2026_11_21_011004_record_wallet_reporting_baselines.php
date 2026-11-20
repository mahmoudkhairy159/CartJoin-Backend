<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_report_status_baselines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedTinyInteger('source_kind'); // 1 account, 2 reconciliation case
            $table->unsignedBigInteger('source_id');
            $table->unsignedTinyInteger('status');
            $table->timestamp('observed_at');
            $table->unique(['tenant_id', 'source_kind', 'source_id'], 'wallet_report_status_source');
        });
        DB::transaction(function (): void {
            $cutover = now('UTC');
            foreach ([1 => 'wallet_accounts', 2 => 'wallet_reconciliation_cases'] as $kind => $source) {
                DB::table('wallet_report_status_baselines')->insertUsing(['tenant_id','source_kind','source_id','status','observed_at'],
                    DB::table($source)->select('tenant_id')->selectRaw('? as source_kind', [$kind])->addSelect('id', 'status')
                        ->selectRaw('? as observed_at', [$cutover]));
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_report_status_baselines');
    }
};
