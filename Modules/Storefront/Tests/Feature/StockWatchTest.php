<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class StockWatchTest extends TestCase
{
    use CreatesActiveVariant, RefreshDatabase;

    public function test_only_subscribed_buyer_is_notified_once_after_stock_returns(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create();
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $stock = app(InventoryServiceInterface::class);
        $balance = $stock->getOrCreateBalance($variant->id, $stock->getDefaultLocation($tenant->id)->id, $tenant->id);
        $balance->update(['on_hand' => 0]);
        $this->mock(NotificationServiceInterface::class)->shouldReceive('sendToUser')->once()->withArgs(fn ($user, $title, $message, $channels, $data) =>
            $user->is($buyer) && $channels === ['database'] && $data['_notification_tenant_id'] === $tenant->id);
        $service = app(StockWatchServiceInterface::class);
        $service->update($tenant->id, $buyer->id, $variant->id, true);
        $service->update($tenant->id, $buyer->id, $variant->id, true);
        $service->notifyAvailable($tenant->id);
        $this->assertDatabaseCount('stock_watches', 1);
        $balance->update(['on_hand' => 2]);
        $service->notifyAvailable($tenant->id);
        $service->notifyAvailable($tenant->id);
        $this->assertDatabaseCount('stock_watches', 0);
    }
}
