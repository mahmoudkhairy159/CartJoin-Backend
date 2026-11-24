<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_helpfulness_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('faq_id')->constrained('faqs')->cascadeOnDelete();
            $table->char('viewer_hash', 64);
            $table->unsignedTinyInteger('helpful');
            $table->timestamps();
            $table->unique(['tenant_id', 'faq_id', 'viewer_hash'], 'faq_helpfulness_viewer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_helpfulness_votes');
    }
};
