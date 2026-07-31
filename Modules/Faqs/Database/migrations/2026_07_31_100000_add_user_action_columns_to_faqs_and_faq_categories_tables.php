<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the morph columns expected by TracksUserActionsTrait, whose
     * creating/updating hooks already try to write them on every
     * authenticated create/update.
     *
     * faqs:        already has nullableMorphs('created_by'); add updated_by.
     * faq_categories: has neither; add both created_by and updated_by.
     */
    public function up(): void
    {
        // faqs — add the missing updated_by morph pair
        Schema::table('faqs', function (Blueprint $table) {
            $table->nullableMorphs('updated_by');
        });

        // faq_categories — add both created_by and updated_by morph pairs
        Schema::table('faq_categories', function (Blueprint $table) {
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
        });
    }

    /**
     * Reverse the migration — drop exactly what up() added, in reverse order.
     */
    public function down(): void
    {
        // faq_categories — drop updated_by first, then created_by
        Schema::table('faq_categories', function (Blueprint $table) {
            $table->dropMorphs('updated_by');
        });

        Schema::table('faq_categories', function (Blueprint $table) {
            $table->dropMorphs('created_by');
        });

        // faqs — drop updated_by
        Schema::table('faqs', function (Blueprint $table) {
            $table->dropMorphs('updated_by');
        });
    }
};
