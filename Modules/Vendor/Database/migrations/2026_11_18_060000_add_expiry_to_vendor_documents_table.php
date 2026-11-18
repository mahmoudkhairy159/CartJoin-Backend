<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_documents', function (Blueprint $table): void {
            $table->date('expires_on')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_documents', function (Blueprint $table): void {
            $table->dropIndex(['expires_on']);
            $table->dropColumn('expires_on');
        });
    }
};
