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
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->timestamp('removed_at')->nullable()->index();
            $table->string('url_origin')->nullable();
        });
        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->timestamp('payload_purged_at')->nullable();
            $table->index(['tenant_id', 'created_at'], 'twd_retention');
        });
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->unsignedInteger('response_size')->nullable();
        });
        Schema::table('tenant_webhook_events', function (Blueprint $table): void {
            $table->timestamp('snapshot_purged_at')->nullable();
        });
        DB::table('tenant_webhooks')->select(['id', 'url'])->chunkById(250, function ($rows): void {
            foreach ($rows as $row) {
                $host = parse_url($row->url, PHP_URL_HOST);
                if (is_string($host) && strlen($host) <= 247) {
                    DB::table('tenant_webhooks')->where('id', $row->id)->update(['url_origin' => 'https://'.strtolower($host)]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenant_webhook_events', fn (Blueprint $table) => $table->dropColumn('snapshot_purged_at'));
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn(['duration_ms', 'failure_code', 'response_size']);
        });
        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropIndex('twd_retention');
            $table->dropColumn('payload_purged_at');
        });
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->dropIndex(['removed_at']);
            $table->dropColumn(['removed_at', 'url_origin']);
        });
    }
};
