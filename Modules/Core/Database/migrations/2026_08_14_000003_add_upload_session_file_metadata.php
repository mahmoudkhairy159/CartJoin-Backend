<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upload_sessions', function (Blueprint $table) {
            $table->uuid('upload_group_uuid')->nullable()->after('actor_id');
            $table->string('model')->nullable()->after('upload_group_uuid');
            $table->string('disk')->default('s3')->after('model');
            $table->string('s3_key')->nullable()->after('disk');
            $table->string('file_name')->nullable()->after('s3_key');
            $table->string('file_type')->nullable()->after('file_name');
            $table->unsignedBigInteger('file_size_bytes')->nullable()->after('file_type');

            $table->index(['upload_group_uuid'], 'upload_sessions_group_idx');
            $table->index(['actor_type', 'actor_id', 'status'], 'upload_sessions_actor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('upload_sessions', function (Blueprint $table) {
            $table->dropIndex('upload_sessions_actor_status_idx');
            $table->dropIndex('upload_sessions_group_idx');
            $table->dropColumn([
                'upload_group_uuid',
                'model',
                'disk',
                's3_key',
                'file_name',
                'file_type',
                'file_size_bytes',
            ]);
        });
    }
};
