<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\TenantRoute\App\Enums\RouteShiftRerouteRequest\RouteShiftRerouteRequestStatusEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('route_shift_reroute_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('old_route_shift_id')->constrained('route_shifts')->cascadeOnDelete();
            $table->foreignId('new_route_shift_id')->constrained('route_shifts')->cascadeOnDelete();
            $table->foreignId('requested_route_shift_stop_id')->comment('Stop ID chosen by user');
            $table->foreignId('approved_route_shift_stop_id')->nullable()->comment('Stop ID overridden by admin (optional)');
            $table->tinyInteger('status')->default(RouteShiftRerouteRequestStatusEnum::PENDING->value);
            $table->tinyInteger('rejection_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');

            $table->foreign('requested_route_shift_stop_id', 'fk_rrr_req_stop_id')
                ->references('id')
                ->on('route_shift_stops')
                ->cascadeOnDelete();

            $table->foreign('approved_route_shift_stop_id', 'fk_rrr_appr_stop_id')
                ->references('id')
                ->on('route_shift_stops')
                ->nullOnDelete();

            $table->index(['user_id', 'status']);
            $table->index(['old_route_shift_id', 'status']);
            $table->index(['new_route_shift_id', 'status']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('route_shift_reroute_requests');
    }
};
