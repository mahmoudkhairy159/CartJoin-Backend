<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryLocationTranslation;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RejectsModelWriteOnce;
use Tests\TestCase;

final class OrderFulfillmentLocationTest extends TestCase
{
    use RefreshDatabase;
    use RejectsModelWriteOnce;

    public static function warehouseWrites(): array
    {
        return [
            'warehouse' => [InventoryLocation::class],
            'translated name' => [InventoryLocationTranslation::class],
        ];
    }

    #[DataProvider('warehouseWrites')]
    public function test_a_refused_default_warehouse_write_rolls_back_both_names_and_can_retry(string $model): void
    {
        $tenant = Tenant::factory()->create();
        $warehouse = fn () => app(InventoryServiceInterface::class)->getDefaultLocation($tenant->id);

        $this->rejectOnce($model, 'creating', $warehouse);
        $this->assertDatabaseMissing('inventory_locations', ['tenant_id' => $tenant->id]);
        $this->assertDatabaseCount('inventory_location_translations', 0);

        $saved = $warehouse();
        self::assertSame($saved->id, $warehouse()->id);
        self::assertEqualsCanonicalizing(['en', 'ar'], $saved->translations()->pluck('locale')->all());
    }
}
