<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\HR\App\Enums\AttachmentTypeEnum;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();

            // NOTE: Payslips are managed at SYSTEM LEVEL (main company)
            // This ensures centralized payroll management and compliance
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->year('pay_year');
            $table->tinyInteger('pay_month')->comment('1-12 representing January to December');
            $table->string('attachment')->nullable();
            $table->tinyInteger('attachment_type')->default(AttachmentTypeEnum::IMAGE->value);
            // Add polymorphic audit columns
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type
            $table->timestamps();

            $table->unique(['driver_id', 'pay_year', 'pay_month']);
            $table->index(['driver_id', 'pay_year', 'pay_month']);
            $table->index(['pay_year', 'pay_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
