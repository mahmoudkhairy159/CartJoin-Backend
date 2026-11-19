<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cohort_guest_claim_facts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('guest_user_id');
            $t->unsignedBigInteger('buyer_user_id');
            $t->timestamp('claimed_at');
            $t->unique(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_guest_claim_facts');
    }
};
