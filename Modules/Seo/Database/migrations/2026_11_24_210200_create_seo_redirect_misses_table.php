<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_redirect_misses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('observed_on')->index();
            $table->char('path_key', 64);
            $table->string('path', 160);
            $table->unsignedInteger('hit_count')->default(1);
            $table->dateTime('last_seen_at');
            $table->unique(['tenant_id', 'observed_on', 'path_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_redirect_misses');
    }
};
