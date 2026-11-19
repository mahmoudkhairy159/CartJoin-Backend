<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_registration_facts', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->unsignedBigInteger('origin_tenant_id')->nullable(); // Immutable statistical reference, not ownership/FK.
            $t->tinyInteger('origin_kind'); // 1 store, 2 explicitly Platform, 3 unknown.
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at');
            $t->timestamp('recorded_at');
            $t->index(['origin_tenant_id', 'occurred_at']);
        });
        Schema::create('customer_relationship_facts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id');
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at');
            $t->timestamp('recorded_at');
            $t->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_relationship_facts');
        Schema::dropIfExists('customer_registration_facts');
    }
};
