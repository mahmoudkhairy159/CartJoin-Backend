<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->foreign('vendor_id')
                ->references('id')
                ->on('vendors')
                ->cascadeOnDelete();
            $table->tinyInteger('permission_type')->default(VendorRolePermissionType::ALL->value);
            $table->json('permissions')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['permission_type']);
            $table->index(['vendor_id']);
          
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_roles');
    }
};
