<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('session_hash', 64)->unique();
            $table->tinyInteger('surface');
            $table->unsignedInteger('token_version');
            $table->timestamp('expires_at')->index();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'token_version', 'revoked_at']);
        });
        Schema::table('fcm_tokens', function (Blueprint $table): void {
            $table->foreignId('customer_session_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fcm_tokens', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_session_id'));
        Schema::dropIfExists('customer_sessions');
    }
};
