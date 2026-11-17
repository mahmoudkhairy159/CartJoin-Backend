<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration
{
    public function up(): void { Schema::table('tenants',fn(Blueprint $table)=>$table->string('email')->nullable()->change()); }
    public function down(): void
    {
        if(DB::table('tenants')->whereNull('email')->exists())throw new RuntimeException('Phone-only tenant records require an explicit email migration before rollback.');
        Schema::table('tenants',fn(Blueprint $table)=>$table->string('email')->nullable(false)->change());
    }
};
