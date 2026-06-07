<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Enums\ResignationRequestTypeEnum;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('resignation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->date('last_working_day')->nullable();

            $table->text('reason');

            $table->tinyInteger('resignation_type')->default(ResignationRequestTypeEnum::VOLUNTARY->value);

            $table->string('attachment')->nullable();
            $table->tinyInteger('attachment_type')->default(AttachmentTypeEnum::IMAGE->value);

            $table->tinyInteger('status')->default(ResignationRequestStatusEnum::PENDING->value);

            $table->text('hr_comments')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type

            $table->index(['status']);
            $table->index(['driver_id']);
            $table->index(['resignation_type', 'status']);
            $table->index(['reviewed_by', 'reviewed_at']);
            $table->index(['last_working_day']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resignation_requests');
    }
};
