<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table): void {
            $table->dateTime('period_start')->change();
            $table->dateTime('period_end')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('settlements')->whereTime('period_start', '<>', '00:00:00')
            ->orWhereTime('period_end', '<>', '00:00:00')->exists()) {
            throw new RuntimeException('Settlement history contains times that date columns cannot preserve.');
        }

        Schema::table('settlements', function (Blueprint $table): void {
            $table->date('period_start')->change();
            $table->date('period_end')->change();
        });
    }
};
