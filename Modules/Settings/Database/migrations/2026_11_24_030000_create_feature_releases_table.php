<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Settings\App\Support\FlashSaleRelease;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_releases', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->unsignedTinyInteger('enabled');
            $table->unsignedTinyInteger('percentage');
            $table->json('tenant_ids');
            $table->string('owner', 120)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedTinyInteger('managed')->default(0);
            $table->timestamps();
        });

        $baseline = FlashSaleRelease::legacySnapshot();
        $baseline['tenant_ids'] = json_encode($baseline['tenant_ids'], JSON_THROW_ON_ERROR);
        DB::table('feature_releases')->insert($baseline + [
            'key' => FlashSaleRelease::KEY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_releases');
    }
};
