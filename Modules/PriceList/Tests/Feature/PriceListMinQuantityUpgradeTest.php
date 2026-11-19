<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PriceListMinQuantityUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_rolling_back_repair_preserves_a_preexisting_min_quantity_column(): void
    {
        $this->repair()->down();

        $this->assertTrue(Schema::hasColumn('price_list_items', 'min_quantity'));
    }

    public function test_repair_adds_the_missing_column_on_an_already_migrated_legacy_table(): void
    {
        $repair = $this->repair();
        $repair->down();
        Schema::table('price_list_items', function (Blueprint $table): void {
            $table->dropColumn('min_quantity');
        });

        $repair->up();
        $this->assertTrue(Schema::hasColumn('price_list_items', 'min_quantity'));

        $repair->down();
        $this->assertFalse(Schema::hasColumn('price_list_items', 'min_quantity'));
    }

    private function repair(): Migration
    {
        return require module_path('PriceList', 'Database/migrations/2026_11_19_170100_repair_min_quantity_in_price_list_items_table.php');
    }
}
