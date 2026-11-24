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
        if (! Schema::hasTable('archived_faq_category_translations')) {
            Schema::create('archived_faq_category_translations', function (Blueprint $table): void {
                $table->unsignedBigInteger('id')->primary();
                $table->foreignId('faq_category_id')->constrained('faq_categories')->cascadeOnDelete();
                $table->string('locale', 10);
                $table->string('name');
                $table->string('slug');
            });
        }

        // Preserve duplicate legacy rows for operator review and rollback.
        DB::table('faq_category_translations as candidate')
            ->select('candidate.*')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('faq_category_translations as first')
                    ->whereColumn('first.faq_category_id', 'candidate.faq_category_id')
                    ->whereColumn('first.locale', 'candidate.locale')
                    ->whereColumn('first.id', '<', 'candidate.id');
            })
            ->chunkById(200, function ($rows): void {
                DB::transaction(function () use ($rows): void {
                    DB::table('archived_faq_category_translations')->insert($rows->map(fn ($row) => (array) $row)->all());
                    DB::table('faq_category_translations')->whereIn('id', $rows->pluck('id'))->delete();
                });
            }, 'candidate.id', 'id');

        if (! Schema::hasIndex('faq_category_translations', 'faq_category_locale_unique')) {
            Schema::table('faq_category_translations', function (Blueprint $table): void {
                $table->unique(['faq_category_id', 'locale'], 'faq_category_locale_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('faq_category_translations', 'faq_category_locale_unique')) {
            Schema::table('faq_category_translations', function (Blueprint $table): void {
                $table->dropUnique('faq_category_locale_unique');
            });
        }

        DB::table('archived_faq_category_translations')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $alreadyPresent = DB::table('faq_category_translations')
                    ->where('faq_category_id', $row->faq_category_id)
                    ->where('locale', $row->locale)->where('slug', $row->slug)->exists();
                if (! $alreadyPresent) {
                    $data = (array) $row;
                    if (DB::table('faq_category_translations')->where('id', $row->id)->exists()) {
                        unset($data['id']);
                    }
                    DB::table('faq_category_translations')->insert($data);
                }
            }
        });

        Schema::dropIfExists('archived_faq_category_translations');
    }
};
