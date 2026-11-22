<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_group_members', function (Blueprint $table): void {
            $table->foreignId('segment_version_id')->nullable()->constrained('user_group_segment_versions')->cascadeOnDelete();
            $table->timestamp('evaluated_at')->nullable();
        });

        Schema::create('user_group_member_exclusions', function (Blueprint $table): void {
            $table->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_customer_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_group_id', 'tenant_customer_id'], 'user_group_member_exclusions_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_group_member_exclusions');
        Schema::table('user_group_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('segment_version_id');
            $table->dropColumn('evaluated_at');
        });
    }
};
