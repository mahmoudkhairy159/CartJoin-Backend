<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_blocks', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('key');
            // ContentBlockType: 1 = html, 2 = text, 3 = markdown.
            $table->unsignedTinyInteger('type')->default(1);
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->index(['tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_blocks');
    }
};
