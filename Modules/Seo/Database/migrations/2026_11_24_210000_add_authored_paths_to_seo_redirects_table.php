<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Seo\App\Support\RedirectUrl;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_redirects', function (Blueprint $table): void {
            $table->string('authored_to_path')->nullable();
            $table->char('from_path_key', 64)->nullable();
            // Preserve the configured target for diagnostics after deletion.
            $table->unsignedBigInteger('target_product_id')->nullable();
            $table->unique(['tenant_id', 'from_path_key']);
        });

        DB::table('seo_redirects')->select('id', 'tenant_id', 'from_path', 'to_path', 'is_active')
            ->chunkById(500, function ($redirects): void {
                foreach ($redirects as $redirect) {
                    $source = RedirectUrl::relative($redirect->from_path);
                    $key = $source === null || RedirectUrl::reserved($source) ? null : RedirectUrl::keys($source)[0];
                    if ($key !== null && DB::table('seo_redirects')->where('tenant_id', $redirect->tenant_id)
                        ->where('from_path_key', $key)->exists()) {
                        $key = null;
                    }
                    DB::table('seo_redirects')->where('id', $redirect->id)->update([
                        'authored_to_path' => $redirect->to_path,
                        'from_path_key' => $key,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('seo_redirects', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'from_path_key']);
            $table->dropColumn(['authored_to_path', 'from_path_key', 'target_product_id']);
        });
    }
};
