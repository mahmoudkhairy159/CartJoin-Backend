<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_settings', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedTinyInteger('announcement_bar_enabled')->default(0);
            $table->string('announcement_bar_text')->nullable();
            $table->string('announcement_bar_url')->nullable();

            $table->unsignedTinyInteger('maintenance_mode')->default(0);
            $table->text('maintenance_message')->nullable();

            $table->unsignedTinyInteger('cookie_consent_enabled')->default(0);
            $table->string('footer_copyright_text')->nullable();

            $table->json('social_links')->nullable();
            $table->longText('custom_css')->nullable();

            $table->string('favicon')->nullable();
            $table->string('logo')->nullable();
            $table->string('og_default_image')->nullable();

            $table->timestamps();

            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_settings');
    }
};
