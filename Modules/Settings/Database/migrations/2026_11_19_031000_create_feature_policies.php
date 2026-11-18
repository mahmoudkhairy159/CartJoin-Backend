<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_policy_defaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('feature_key', 100);
            $table->unsignedTinyInteger('master_enabled')->default(1);
            $table->unsignedTinyInteger('default_enabled')->default(1);
            $table->timestamps();
            $table->unique(['tenant_id', 'feature_key'], 'feature_policy_defaults_scope_unique');
        });

        Schema::create('feature_policy_vendor_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->string('feature_key', 100);
            $table->unsignedTinyInteger('enabled');
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id', 'feature_key'], 'feature_policy_vendor_scope_unique');
            $table->foreign(['tenant_id', 'vendor_id'], 'feature_policy_vendor_workspace_fk')
                ->references(['tenant_id', 'vendor_id'])->on('tenant_vendors')->cascadeOnDelete();
        });

        Schema::create('feature_policy_customer_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('feature_key', 100);
            $table->unsignedTinyInteger('enabled');
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'feature_key'], 'feature_policy_customer_scope_unique');
            $table->foreign(['tenant_id', 'user_id'], 'feature_policy_customer_membership_fk')
                ->references(['tenant_id', 'user_id'])->on('tenant_customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_policy_customer_overrides');
        Schema::dropIfExists('feature_policy_vendor_overrides');
        Schema::dropIfExists('feature_policy_defaults');
    }
};
