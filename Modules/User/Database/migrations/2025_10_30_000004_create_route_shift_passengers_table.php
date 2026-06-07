<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('route_shift_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_shift_id')->constrained('route_shifts')->cascadeOnDelete();
            $table->foreignId('pickup_stop_id')->constrained('route_shift_stops')->cascadeOnDelete();
            $table->foreignId('drop_off_stop_id')->constrained('route_shift_stops')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->timestamps();
            $table->nullableMorphs('created_by'); // creates created_by_id, created_by_type
            $table->nullableMorphs('updated_by'); // creates updated_by_id, updated_by_type
            $table->unique(['route_shift_id', 'user_id'], 'rsp_shift_user_unique');
            $table->index(['pickup_stop_id']);
            $table->index(['drop_off_stop_id']);
            $table->index(['user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('route_shift_passengers');
    }
};
