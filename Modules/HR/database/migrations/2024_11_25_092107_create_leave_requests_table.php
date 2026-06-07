<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\HR\App\Enums\AttachmentTypeEnum;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveTypeEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();

            // NOTE: Time off requests are managed at SYSTEM LEVEL (main company)
            // This ensures centralized HR management across all tenants
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->tinyInteger('request_type')->nullable();
            $table->tinyInteger('type')->default(LeaveTypeEnum::LEAVE->value);

            $table->date('start_date')->comment('First day of time off');
            $table->date('end_date')->comment('Last day of time off');
            $table->timestamp('start_time')->nullable()->comment('For partial day requests');
            $table->timestamp('end_time')->nullable()->comment('For partial day requests');
            $table->boolean('is_half_day')->default(false)->comment('Whether this is a half-day request');
            $table->integer('total_days');
            $table->text('reason')->nullable();

            $table->tinyInteger('status')->default(LeaveRequestStatusEnum::PENDING->value);

            $table->string('attachment')->nullable();
            $table->tinyInteger('attachment_type')->default(AttachmentTypeEnum::IMAGE->value);

            $table->text('hr_comments')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type

            $table->index(['status']);
            $table->index(['driver_id', 'start_date']);
            $table->index(['type', 'status']);
            $table->index(['approved_by', 'approved_at']);
            $table->index(['start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
