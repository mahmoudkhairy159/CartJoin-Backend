<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('code')->unique();
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->decimal('points_per_currency_unit', 10, 4)->default(1);
            $table->decimal('currency_per_point_redemption', 10, 4)->default(0);
            $table->unsignedInteger('min_redemption_points')->default(0);
            $table->decimal('max_redemption_percentage', 5, 2)->default(100)->unsigned();
            $table->unsignedInteger('points_expiry_days')->default(365);

            $table->unsignedInteger('first_order_bonus')->default(0);
            $table->unsignedInteger('referral_bonus')->default(0);
            $table->unsignedInteger('birthday_bonus')->default(0);
            $table->unsignedInteger('review_published_bonus')->default(0);

            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_programs');
    }
};
