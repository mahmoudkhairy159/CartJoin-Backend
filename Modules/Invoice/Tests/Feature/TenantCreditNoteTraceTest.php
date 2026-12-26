<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class TenantCreditNoteTraceTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    public function test_staff_lists_credit_notes_for_the_exact_order_or_refund_leg(): void
    {
        Queue::fake();
        $this->setUpInvoiceFixtures();

        $first = $this->createPaidOrder('80.00');
        $second = $this->createPaidOrder('40.00', $first->user_id);
        [$firstItem] = $this->createOrderItems($first, [['line_total' => '80.00']]);
        [$secondItem] = $this->createOrderItems($second, [['line_total' => '40.00']]);
        $this->markInvoicePaid(
            app(InvoiceServiceInterface::class)->issueForOrders([$first, $second], $first->user_id, 'credit-note-trace'),
        );

        $firstRefund = $this->createSettledRefund($first, [['order_item_id' => $firstItem->id, 'amount' => '10.00']]);
        $secondRefund = $this->createSettledRefund($second, [['order_item_id' => $secondItem->id, 'amount' => '20.00']]);
        $service = app(CreditNoteServiceInterface::class);
        $firstNote = $service->issueForRefund($firstRefund);
        $secondNote = $service->issueForRefund($secondRefund);
        $firstNote->forceFill([
            'pdf_path' => 'private-storage-marker/document.pdf',
            'issued_at' => '2026-05-10 23:59:59',
        ])->saveQuietly();
        $secondNote->forceFill(['issued_at' => '2026-05-11 00:00:00'])->saveQuietly();
        $this->assertTrue($service->detailForTenant($this->tenantId, $firstNote->id)->relationLoaded('items'));
        $this->assertNull($service->detailForTenant($this->tenantId + 1, $firstNote->id));
        $this->assertFalse($service->findForTenant($this->tenantId, $firstNote->id)->relationLoaded('items'));
        $url = '/api/tenant/v1/credit-notes';
        config(['tenancy.enabled' => true]);

        $this->getJson($url)->assertUnauthorized();
        $denied = TenantAdmin::factory()->forTenant($this->tenantId)->create();
        $this->actingAs($denied, 'tenant-api')->getJson($url)->assertForbidden();

        $staff = $this->creditNoteReader($this->tenantId);
        $this->actingAs($staff, 'tenant-api');
        $this->getJson($url.'?search=private-storage-marker')->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $firstNote->id);
        $this->getJson($url.'?issuedAtFrom=2026-05-10&issuedAtTo=2026-05-10')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $firstNote->id);
        $this->getJson($url.'?issued_at_to=2026-05-10%2023:59:58')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?orderId='.$first->id)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $firstNote->id);
        $this->getJson($url.'?refundId='.$secondRefund->id)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $secondNote->id);
        $this->getJson($url.'?orderId='.$first->id.'&refundId='.$secondRefund->id)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?orderId=invalid')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?invoiceId[]=1&refundId[]=1&orderId[]=1&search[]=x&issuedAtFrom=invalid')
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['invoiceId', 'refundId', 'orderId', 'search', 'issuedAtFrom']);
        $this->getJson($url.'?order_id='.$first->id)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $firstNote->id);

        $foreignTenant = Tenant::factory()->create();
        $foreignStaff = $this->creditNoteReader($foreignTenant->id);
        $this->actingAs($foreignStaff, 'tenant-api');
        $this->getJson($url.'?orderId='.$first->id)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($url.'?refundId='.$secondRefund->id)->assertOk()->assertJsonCount(0, 'data.data');
    }

    private function creditNoteReader(int $tenantId): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['credit-notes.show'],
        ]);

        return TenantAdmin::factory()->forTenant($tenantId)->create(['role_id' => $role->id]);
    }
}
