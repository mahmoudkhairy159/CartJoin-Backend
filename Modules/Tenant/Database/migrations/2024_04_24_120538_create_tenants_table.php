<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Enums\TenantTypeEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Client code
            $table->tinyInteger('type')->default(TenantTypeEnum::RETAILER)->index();
            $table->tinyInteger('is_active')->default(1)->index();
            $table->string('email')->nullable()->unique()->index();
            $table->string('phone')->unique()->index();
            $table->string('image')->nullable(); // logo
            // Add polymorphic audit columns
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type
            $table->timestamps();
            $table->index(['is_active', 'type']);
            $table->index(['code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
