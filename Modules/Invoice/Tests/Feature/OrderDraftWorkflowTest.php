<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\App\Jobs\DeliverOrderDraftReminder;
use Modules\Invoice\App\Jobs\QueueDueOrderDraftReminders;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Models\Notification;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Enums\TenantDomainStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class OrderDraftWorkflowTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    private const STAFF_DRAFTS = '/api/tenant/v1/order-drafts';

    private const BUYER_DRAFTS = '/api/user/v1/order-drafts';

    private const STOREFRONT_ORIGIN = 'https://assisted-checkout.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        $this->setUpCheckoutFixtures();
        config([
            'tenancy.enabled' => true,
            'cart.default_currency' => 'USD',
            'invoice.order_draft_storefronts' => [$this->tenantId => self::STOREFRONT_ORIGIN],
        ]);
        Currency::factory()->usd()->create(['id' => 1]);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($this->user);
    }

    public function test_staff_draft_places_one_invoice_from_draft_lines_and_leaves_buyer_cart_intact(): void
    {
        $variant = $this->stockedVariant();
        $cart = $this->createCart();
        $cartLine = $this->addCartItem($cart, $this->createActiveVariant(), 3, '9.00');
        $draft = $this->createDraft($variant, remindBuyer: true);

        $uri = self::BUYER_DRAFTS.'/'.$draft;
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $this->getJson($uri)->assertOk()->assertJsonPath('data.items.0.variant_id', $variant->id);

        $checkout = $this->checkoutPayload();
        $this->postJson($uri.'/quote', ['shipping_address' => $checkout['shipping_address']])
            ->assertOk()
            ->assertJsonPath('data.shipping_options.0.id', 1)
            ->assertJsonPath('data.quote', null);

        $quote = $this->postJson($uri.'/quote', $checkout)->assertOk()
            ->assertJsonPath('data.quote.grand_total', '20.00');
        $confirm = [...$checkout, 'quote_revision' => $quote->json('data.quote.revision')];

        $placement = $this->postJson($uri.'/confirm', $confirm)->assertCreated()
            ->assertJsonPath('data.invoice.grand_total', '20.00');
        $invoiceId = $placement->json('data.invoice.id');

        $this->postJson($uri.'/confirm', $confirm)->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson($uri)->assertOk()->assertJsonPath('data.status', 'placed')->assertJsonPath('data.invoice_id', $invoiceId);

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('orders', ['invoice_id' => $invoiceId, 'user_id' => $this->userId, 'tenant_id' => $this->tenantId]);
        $this->assertDatabaseHas('order_items', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->assertDatabaseHas('inventory_reservations', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', ['id' => $cartLine->id, 'cart_id' => $cart->id, 'quantity' => 3]);
        $this->assertDatabaseHas('order_draft_reminders', ['id' => $this->reminderId($draft), 'sent_at' => null]);
        $this->assertDatabaseMissing('order_draft_reminders', ['id' => $this->reminderId($draft), 'suppressed_at' => null]);
        $this->travel(20)->hours();
        $this->deliver($this->reminderId($draft));
        $this->assertDatabaseMissing('system_notifications', ['type' => Notification::PRIVATE_ORDER_DRAFT_TYPE]);
        DB::table('invoices')->where('id', $invoiceId)->update(['paid_at' => now()]);
        $this->actingAs($this->draftStaff(), 'tenant-api')->getJson(self::STAFF_DRAFTS)->assertOk()
            ->assertJsonPath('data.last_30_days', ['created' => 1, 'placed' => 1, 'paid' => 1,
                'reminders_requested' => 1, 'reminders_sent' => 0, 'reminders_suppressed' => 1]);
    }

    public function test_repriced_draft_requires_reviewing_its_new_quote_before_placement(): void
    {
        $variant = $this->stockedVariant();
        $uri = self::BUYER_DRAFTS.'/'.$this->createDraft($variant);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);

        $checkout = $this->checkoutPayload();
        $revision = $this->postJson($uri.'/quote', $checkout)->assertOk()->json('data.quote.revision');
        $variant->update(['price' => '12.00']);

        $stale = $this->postJson($uri.'/confirm', [...$checkout, 'quote_revision' => $revision])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['quote_revision']])
            ->assertJsonPath('quote.grand_total', '24.00');
        $this->assertNotSame($revision, $stale->json('quote.revision'));
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('inventory_reservations', 0);

        $this->postJson($uri.'/confirm', [...$checkout, 'quote_revision' => $stale->json('quote.revision')])
            ->assertCreated()
            ->assertJsonPath('data.invoice.grand_total', '24.00');
    }

    public function test_existing_draft_remains_readable_and_only_new_placement_pauses_during_maintenance(): void
    {
        $uri = self::BUYER_DRAFTS.'/'.$this->createDraft($this->stockedVariant());
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $checkout = $this->checkoutPayload();
        $revision = $this->postJson($uri.'/quote', $checkout)->assertOk()->json('data.quote.revision');
        $confirm = [...$checkout, 'quote_revision' => $revision];
        $settings = app(StorefrontSettingsServiceInterface::class);
        $settings->update(['maintenance_mode' => true], $this->tenantId);

        $this->getJson($uri)->assertOk();
        $this->postJson($uri.'/confirm', $confirm)->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('inventory_reservations', 0);

        $settings->update(['maintenance_mode' => false], $this->tenantId);
        $invoiceId = $this->postJson($uri.'/confirm', $confirm)->assertCreated()->json('data.invoice.id');
        $settings->update(['maintenance_mode' => true], $this->tenantId);
        $this->postJson($uri.'/confirm', $confirm)->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_new_assisted_drafts_use_verified_origin_and_the_active_tenant_currency(): void
    {
        $verifiedHost = 'verified-assisted.example.test';
        DB::table('tenant_domains')->insert([
            'tenant_id' => $this->tenantId,
            'hostname' => $verifiedHost,
            'verified_hostname' => $verifiedHost,
            'verification_token' => Str::random(48),
            'status' => TenantDomainStatus::VERIFIED->value,
            'primary_tenant_id' => $this->tenantId,
        ]);
        $preferred = Currency::factory()->create(['code' => 'EGP', 'is_active' => 1]);
        DB::table('tenant_settings')->where('tenant_id', $this->tenantId)->update(['currency_id' => $preferred->id]);
        $variant = $this->stockedVariant();
        $this->actingAs($this->draftStaff(), 'tenant-api');
        $first = $this->postJson(self::STAFF_DRAFTS, $this->draftPayload($variant))
            ->assertCreated()->assertJsonPath('data.currency', 'EGP');
        $first->assertJsonPath('data.share_url', 'https://'.$verifiedHost.'/order-drafts/'.$first->json('data.id'));

        $preferred->update(['is_active' => 0]);
        $this->postJson(self::STAFF_DRAFTS, $this->draftPayload($variant))
            ->assertCreated()->assertJsonPath('data.currency', 'USD');
        $this->getJson(self::STAFF_DRAFTS)->assertOk()->assertJsonPath('data.items.1.currency', 'EGP');
    }

    public function test_draft_is_hidden_from_another_buyer_in_the_same_store(): void
    {
        $uri = self::BUYER_DRAFTS.'/'.$this->createDraft($this->stockedVariant());
        $otherBuyer = User::factory()->create(['tenant_id' => $this->tenantId]);

        $this->actingAs($otherBuyer, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $this->getJson($uri)->assertNotFound();
        $this->postJson($uri.'/quote', $this->checkoutPayload())->assertNotFound();
        $this->postJson($uri.'/confirm', [...$this->checkoutPayload(), 'quote_revision' => str_repeat('a', 64)])->assertNotFound();
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_staff_without_draft_permission_cannot_create_one(): void
    {
        $staff = TenantAdmin::factory()->forTenant($this->tenantId)->create();

        $this->actingAs($staff, 'tenant-api')
            ->postJson(self::STAFF_DRAFTS, $this->draftPayload($this->stockedVariant()))
            ->assertForbidden();
        $this->assertDatabaseCount('order_drafts', 0);
    }

    public function test_opted_in_draft_gets_one_bilingual_inbox_notice_in_the_final_six_hours(): void
    {
        $start = now()->floorSecond();
        $this->travelTo($start);
        $this->user->update(['preferable_language' => 'ar']);
        $this->actingAs($this->draftStaff(), 'tenant-api');
        $payload = $this->draftPayload($this->stockedVariant());
        $empty = ['created' => 0, 'placed' => 0, 'paid' => 0, 'reminders_requested' => 0,
            'reminders_sent' => 0, 'reminders_suppressed' => 0];
        $this->getJson(self::STAFF_DRAFTS)->assertOk()->assertJsonPath('data.last_30_days', $empty);
        $this->postJson(self::STAFF_DRAFTS, [...$payload, 'remind_buyer' => 'send'])
            ->assertUnprocessable()->assertJsonValidationErrors('remind_buyer');
        $legacyDraft = $this->postJson(self::STAFF_DRAFTS, $payload)->assertCreated()
            ->assertJsonPath('data.reminder', null)->json('data.id');
        $this->postJson(self::STAFF_DRAFTS, [...$payload, 'remind_buyer' => false])->assertCreated()
            ->assertJsonPath('data.id', $legacyDraft)->assertJsonPath('data.reminder', null);
        $optIn = [...$payload, 'request_key' => (string) Str::uuid(), 'remind_buyer' => true];
        $draft = $this->postJson(self::STAFF_DRAFTS, $optIn)->assertCreated()
            ->assertJsonPath('data.reminder.status', 'scheduled')
            ->assertJsonPath('data.reminder.scheduled_for', $start->copy()->addHours(18)->toIso8601String())
            ->json('data.id');
        $this->postJson(self::STAFF_DRAFTS, $optIn)->assertCreated()->assertJsonPath('data.id', $draft);
        $this->postJson(self::STAFF_DRAFTS, [...$optIn, 'remind_buyer' => false])->assertConflict();
        $this->assertDatabaseCount('order_draft_reminders', 1);

        $id = $this->reminderId($draft);
        Bus::fake([DeliverOrderDraftReminder::class]);
        $this->travelTo($start->copy()->addHours(18)->subSecond());
        app()->call([new QueueDueOrderDraftReminders, 'handle']);
        Bus::assertNotDispatched(DeliverOrderDraftReminder::class);
        $this->deliver($id);
        $this->assertDatabaseMissing('system_notifications', ['type' => Notification::PRIVATE_ORDER_DRAFT_TYPE]);

        $this->travelTo($start->copy()->addHours(18));
        app()->call([new QueueDueOrderDraftReminders, 'handle']);
        Bus::assertDispatched(DeliverOrderDraftReminder::class, fn (DeliverOrderDraftReminder $job): bool => $job->tenantId === $this->tenantId && $job->reminderId === $id && $job->queue === 'maintenance');
        $otherTenant = Tenant::factory()->create();
        $this->deliver($id, (int) $otherTenant->id);
        $this->assertDatabaseMissing('system_notifications', ['type' => Notification::PRIVATE_ORDER_DRAFT_TYPE]);
        $this->deliver($id);
        $this->deliver($id);
        $notification = Notification::where('type', Notification::PRIVATE_ORDER_DRAFT_TYPE)->sole();
        $url = self::STOREFRONT_ORIGIN.'/order-drafts/'.$draft.'?lang=ar';
        $this->assertSame($url, $notification->data['url']);
        $this->assertSame(['ar', 'en'], $notification->translations()->orderBy('locale')->pluck('locale')->all());
        $this->assertSame('database', $notification->channel);
        $this->assertSame($this->userId, (int) $notification->user_id);

        $this->getJson(self::STAFF_DRAFTS)->assertOk()->assertJsonPath('data.items.0.reminder.status', 'sent')
            ->assertJsonPath('data.last_30_days', ['created' => 2, 'placed' => 0, 'paid' => 0,
                'reminders_requested' => 1, 'reminders_sent' => 1, 'reminders_suppressed' => 0]);

        $uri = '/api/user/v1/notifications/'.$notification->id;
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $this->withHeader('Accept-Language', 'ar')->getJson($uri)->assertOk()
            ->assertJsonPath('data.title', __('invoice::drafts.reminder-title', [], 'ar'))
            ->assertJsonPath('data.action_url', $url);
        $this->postJson($uri.'/mark-as-read')->assertOk()->assertJsonPath('data.is_read', true);
        config(['tenancy.enabled' => false]);
        $this->getJson($uri)->assertOk()->assertJsonPath('data.action_url', $url);
        $this->withHeader('X-Tenant-ID', (string) $otherTenant->id)->getJson($uri)->assertNotFound();
        $this->assertNull(app(TenantContextInterface::class)->central(fn () => app(NotificationServiceInterface::class)
            ->findInboxNotification((int) $notification->id, $this->userId, User::class)));
        $otherBuyer = User::factory()->create(['tenant_id' => $this->tenantId]);
        $this->actingAs($otherBuyer, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->getJson($uri)->assertNotFound();
        $this->assertNull(app(NotificationServiceInterface::class)->getNotification((int) $notification->id));
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    #[DataProvider('ineligibleReminders')]
    public function test_due_draft_reminders_are_suppressed_without_sending_when_eligibility_changes(string $condition): void
    {
        $start = now()->floorSecond();
        $this->travelTo($start);
        $draft = $this->createDraft($this->stockedVariant(), remindBuyer: true);
        $id = $this->reminderId($draft);
        $this->travelTo($start->copy()->addHours($condition === 'expired' ? 24 : 18));
        match ($condition) {
            'revoked' => $this->postJson(self::STAFF_DRAFTS.'/'.$draft.'/revoke')->assertOk()
                ->assertJsonPath('data.reminder.status', 'suppressed'),
            'account-blocked' => $this->user->update(['blocked' => 1]),
            'store-customer-blocked' => DB::table('tenant_customers')->where('tenant_id', $this->tenantId)
                ->where('user_id', $this->userId)->update(['blocked' => 1]),
            'invalid-origin' => config(['invoice.order_draft_storefronts' => [$this->tenantId => 'http://unapproved.example.test']]),
            'store-inactive' => $this->tenant->update(['is_active' => 0]),
            default => null,
        };

        $this->deliver($id);
        $this->assertDatabaseMissing('system_notifications', ['type' => Notification::PRIVATE_ORDER_DRAFT_TYPE]);
        $this->assertDatabaseHas('order_draft_reminders', ['id' => $id, 'sent_at' => null, 'suppressed_at' => now()->toDateTimeString()]);
    }

    public static function ineligibleReminders(): array
    {
        return array_map(fn (string $condition): array => [$condition], [
            'revoked', 'account-blocked', 'store-customer-blocked', 'invalid-origin', 'store-inactive', 'expired',
        ]);
    }

    public function test_retry_recovers_after_failed_inbox_write_without_counting_drafts_outside_creation_window(): void
    {
        $start = now()->floorSecond();
        $this->travelTo($start);
        $older = $this->createDraft($this->stockedVariant(), remindBuyer: true);
        $draft = $this->createDraft($this->stockedVariant(), remindBuyer: true);
        $id = $this->reminderId($draft);
        $this->travelTo($start->copy()->addHours(20));
        DB::table('order_drafts')->where('public_id', $older)->update(['created_at' => now()->subDays(31)]);
        $this->deliver($this->reminderId($older));
        $realInbox = app(NotificationServiceInterface::class);
        $this->mock(NotificationServiceInterface::class)->shouldReceive('storeOrderDraftInbox')->once()
            ->andReturnUsing(function (...$arguments) use ($realInbox): void {
                $realInbox->storeOrderDraftInbox(...$arguments);
                throw new RuntimeException('Synthetic failure after the inbox write.');
            });

        try {
            $this->deliver($id);
            $this->fail('The delivery exception did not propagate for retry.');
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic failure after the inbox write.', $error->getMessage());
        }
        $this->assertDatabaseHas('order_draft_reminders', ['id' => $id, 'sent_at' => null, 'suppressed_at' => null]);
        $this->assertSame(1, Notification::where('type', Notification::PRIVATE_ORDER_DRAFT_TYPE)->count());
        $this->app->instance(NotificationServiceInterface::class, $realInbox);
        $this->deliver($id);
        $this->deliver($id);
        $this->assertSame(2, Notification::where('type', Notification::PRIVATE_ORDER_DRAFT_TYPE)->count());

        $this->getJson(self::STAFF_DRAFTS)->assertOk()->assertJsonPath('data.last_30_days', [
            'created' => 1, 'placed' => 0, 'paid' => 0, 'reminders_requested' => 1,
            'reminders_sent' => 1, 'reminders_suppressed' => 0,
        ]);
    }

    private function stockedVariant(): ProductVariant
    {
        $variant = $this->createActiveVariant();
        app(InventoryServiceInterface::class)->initBalance($variant)->update(['on_hand' => 8]);

        return $variant;
    }

    private function createDraft(ProductVariant $variant, bool $remindBuyer = false): string
    {
        $response = $this->actingAs($this->draftStaff(), 'tenant-api')
            ->postJson(self::STAFF_DRAFTS, [...$this->draftPayload($variant), 'remind_buyer' => $remindBuyer])
            ->assertCreated();
        $id = $response->json('data.id');
        $response->assertJsonPath('data.share_url', self::STOREFRONT_ORIGIN.'/order-drafts/'.$id);

        return $id;
    }

    private function draftStaff(): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['order-drafts.manage'],
        ]);

        return TenantAdmin::factory()->forTenant($this->tenantId)->create(['role_id' => $role->id]);
    }

    private function reminderId(string $draft): int
    {
        return (int) DB::table('order_draft_reminders')->where('order_draft_id',
            DB::table('order_drafts')->where('public_id', $draft)->select('id'))->value('id');
    }

    private function deliver(int $id, ?int $tenantId = null): void
    {
        app()->call([new DeliverOrderDraftReminder($tenantId ?? $this->tenantId, $id), 'handle']);
    }

    private function draftPayload(ProductVariant $variant): array
    {
        return [
            'user_id' => $this->userId,
            'request_key' => (string) Str::uuid(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ];
    }

    private function checkoutPayload(): array
    {
        $checkout = $this->validCheckoutData(draft: true);
        $checkout['shipping_address']['phone'] = '+201001234567';

        return [...$checkout, 'payment_method' => 'cod'];
    }
}
