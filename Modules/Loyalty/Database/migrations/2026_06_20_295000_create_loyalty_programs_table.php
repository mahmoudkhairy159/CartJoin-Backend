<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lifecycle status is persisted as a positive tinyInteger using the
 * LoyaltyProgramStatus mapping (1=draft ... 6=inactive). The legacy boolean
 * is_active is retained but mirrored into status; new code reads `status`.
 *
 * current_rule_version_id's foreign key is added by the
 * create_loyalty_program_versions_table migration, since it references a
 * table created after this one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('code');
            $table->tinyInteger('status')->unsigned()->default(1); // LoyaltyProgramStatus
            $table->tinyInteger('is_default')->unsigned()->default(0); // 0|1
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->decimal('points_per_currency_unit', 10, 4)->default(1);
            $table->decimal('currency_per_point_redemption', 10, 4)->default(0);
            $table->unsignedInteger('min_redemption_points')->default(0);
            $table->decimal('max_redemption_percentage', 5, 2)->default(100)->unsigned();
            $table->unsignedInteger('points_expiry_days')->default(365);

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('wind_down_ends_at')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->foreignId('current_rule_version_id')->nullable(); // FK added in version migration
            $table->json('metadata')->nullable();

            $table->unsignedInteger('first_order_bonus')->default(0);
            $table->unsignedInteger('referral_bonus')->default(0);
            $table->unsignedInteger('birthday_bonus')->default(0);
            $table->unsignedInteger('review_published_bonus')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active']);
            $table->index('code');
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'is_default', 'status']);
            $table->index(['tenant_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_programs');
    }
};
