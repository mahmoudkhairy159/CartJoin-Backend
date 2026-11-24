<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_application_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('merchant_applications')->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->string('type', 64);
            $table->string('storage_key')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('retention_ends_at')->nullable()->index();
            $table->unsignedTinyInteger('legal_hold')->default(0);
            $table->timestamps();
            $table->unique(['application_id', 'type']);
        });
        Schema::create('merchant_application_document_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('merchant_applications')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->uuid('reference');
            $table->string('action', 25);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_application_document_access');
        Schema::dropIfExists('merchant_application_documents');
    }
};
