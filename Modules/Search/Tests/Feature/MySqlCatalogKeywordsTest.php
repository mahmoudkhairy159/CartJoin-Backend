<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Product\App\Models\Product;
use Tests\TestCase;

final class MySqlCatalogKeywordsTest extends TestCase
{
    public function test_indexed_search_limits_to_published_tenant_matches_and_orders_exact_identifiers_first(): void
    {
        $database = getenv('CARTJOIN_LOCK_TEST_SCHEMA');
        if (! $database) {
            $this->markTestSkipped('Set CARTJOIN_LOCK_TEST_SCHEMA for isolated InnoDB keyword fixtures.');
        }
        $previous = DB::getDefaultConnection();
        $config = config('database.connections.mysql');
        $config['database'] = $database;
        $config['prefix'] = 'cj_search_'.bin2hex(random_bytes(8)).'_';
        config(['search.keyword_driver' => 'mysql_fulltext', 'database.connections.catalog_test' => $config]);
        DB::setDefaultConnection('catalog_test');

        try {
            Schema::create('products', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('tenant_id');
                $table->unsignedTinyInteger('status');
                $table->string('sku');
                $table->string('slug');
            });
            Schema::create('product_translations', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->string('name');
                $table->string('slug');
                $table->text('description');
            });
            $migration = require base_path('Modules/Product/Database/migrations/2026_11_18_160000_index_catalog_keywords.php');
            $migration->up();
            foreach ([1, 2, 3, 4, 5] as $id) {
                DB::table('products')->insert(['id' => $id, 'tenant_id' => $id === 3 ? 2 : 1, 'status' => $id === 4 ? 1 : 2,
                    'sku' => $id === 2 ? 'bamboo' : "sku-$id", 'slug' => "item-$id"]);
                DB::table('product_translations')->insert(['product_id' => $id, 'name' => "Item $id", 'slug' => "item-$id",
                    'description' => in_array($id, [1, 3, 4], true) ? 'bamboo material' : 'cotton material']);
            }
            $ids = Product::withoutGlobalScopes()->where('tenant_id', 1)->where('status', 2)
                ->filter(['searchContent' => 'bamboo', 'relevance' => 'bamboo'])->pluck('id')->all();
            $this->assertSame([2, 1], $ids);
            $migration->down();
            $this->assertFalse(Schema::hasIndex('product_translations', 'catalog_keywords_ft'));
        } finally {
            Schema::dropIfExists('product_translations');
            Schema::dropIfExists('products');
            DB::setDefaultConnection($previous);
            DB::purge('catalog_test');
        }
    }
}
