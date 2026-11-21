<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\DemoAccountsSeeder;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketMessage;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;

/**
 * `SupportTicketSeeder` creates 3 bare tickets per tenant with no message
 * thread at all (`support_ticket_messages` is always empty). This seeder
 * adds one realistic, fully-threaded "where's my refund" ticket for the
 * showcase customer about the already-`refunded` showcase order: an
 * initial customer message, a vendor-staff reply, and a `RESOLVED` status
 * (the refund already completed per `ShowcaseOrderSeeder`).
 */
class ShowcaseSupportTicketSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseSupportTicketSeeder: anchor tenant/vendor not found.');

            return;
        }

        $refundedOrder = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::REFUNDED->value)
            ->orderBy('id')
            ->first();

        $ownerAdmin = VendorAdmin::withoutGlobalScopes()
            ->where('vendor_id', $vendor->id)
            ->where('email', DemoAccountsSeeder::VENDOR_EMAIL)
            ->first();

        if ($refundedOrder === null || $refundedOrder->user_id === null || $ownerAdmin === null) {
            $this->command?->warn('ShowcaseSupportTicketSeeder: run ShowcaseOrderSeeder and DemoAccountsSeeder first.');

            return;
        }

        $customer = User::withoutGlobalScopes()->find($refundedOrder->user_id);
        $subject = "Refund status for order {$refundedOrder->order_number}";
        $placedRefundAt = $refundedOrder->updated_at ?? Carbon::now()->subDays(5);
        $openedAt = $placedRefundAt->copy()->addHours(6);
        $resolvedAt = $openedAt->copy()->addHours(20);

        $ticket = SupportTicket::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'subject' => $subject,
            ],
            [
                'description' => "I returned my order {$refundedOrder->order_number} and the app shows it as refunded, but I haven't seen the money back in my account yet. Can you confirm the refund was actually processed?",
                'creator_type' => User::class,
                'creator_id' => $refundedOrder->user_id,
                'assigned_type' => VendorAdmin::class,
                'assigned_id' => $ownerAdmin->id,
                'status' => SupportTicketStatus::RESOLVED,
                'priority' => SupportTicketPriority::NORMAL,
                'response' => "Confirmed — the full refund for order {$refundedOrder->order_number} was settled to your original payment method. Please allow your bank 3-5 business days to reflect it.",
                'reviewed_by' => $ownerAdmin->id,
                'reviewed_at' => $resolvedAt,
                'created_at' => $openedAt,
                'updated_at' => $resolvedAt,
            ]
        );

        $customerMessage = SupportTicketMessage::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'ticket_id' => $ticket->id,
                'author_type' => User::class,
                'author_id' => $refundedOrder->user_id,
            ],
            [
                'body' => "Hi, I returned order {$refundedOrder->order_number} and it now shows as refunded on my end, but I still haven't received the money. Where's my refund?",
                'visibility' => 1, // public
                'created_at' => $openedAt,
                'updated_at' => $openedAt,
            ]
        );

        $replyMessage = SupportTicketMessage::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'ticket_id' => $ticket->id,
                'author_type' => VendorAdmin::class,
                'author_id' => $ownerAdmin->id,
            ],
            [
                'body' => "Thanks for your patience — I checked with our payments team and the refund for {$refundedOrder->order_number} was successfully processed on our side. It can take 3-5 business days for your bank to post it. Let us know if it's still missing after that window.",
                'visibility' => 1, // public
                'created_at' => $resolvedAt,
                'updated_at' => $resolvedAt,
            ]
        );

        $this->seedStatistics('ShowcaseSupportTicketSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Order' => $refundedOrder->order_number,
            'Customer' => $customer?->name,
            'Ticket id' => $ticket->id,
            'Ticket status' => $ticket->status->name,
            'Messages' => 2,
            'Customer message id' => $customerMessage->id,
            'Vendor reply id' => $replyMessage->id,
        ]);
    }
}
