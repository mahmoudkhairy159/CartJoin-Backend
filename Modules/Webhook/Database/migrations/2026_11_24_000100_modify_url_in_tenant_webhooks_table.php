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
            $table->string('url', 2048)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('tenant_webhooks')->whereRaw('length(url) > ?', [255])->exists()) {
            throw new LogicException('Cannot narrow webhook URLs while long URLs are stored.');
        }

        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->string('url')->change();
        });
    }
};
