<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->unsignedTinyInteger('destination_type')->nullable()
                ->comment('1=product, 2=category, 3=CMS page, 4=flash sale');
            $table->unsignedBigInteger('destination_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->dropColumn(['destination_type', 'destination_id']);
        });
    }
};
