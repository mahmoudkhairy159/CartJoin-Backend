<?php

declare(strict_types=1);

namespace Modules\SupportTicket\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

/**
 * Idempotent Egyptian customer-support ticket samples (first 5 tenants).
 */
class SupportTicketSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('SupportTicketSeeder: no tenants.');

            return;
        }

        $samples = [
            [
                'subject' => 'تأخير الشحن إلى مدينة نصر',
                'description' => 'My order to Nasr City is 2 days late. Tracking shows stuck in Cairo hub.',
                'status' => SupportTicketStatus::SUBMITTED,
                'priority' => SupportTicketPriority::HIGH,
            ],
            [
                'subject' => 'Payment deducted via Fawry but order unpaid',
                'description' => 'Paid at Fawry kiosk in Alexandria; order still shows awaiting payment.',
                'status' => SupportTicketStatus::REVIEWING,
                'priority' => SupportTicketPriority::URGENT,
            ],
            [
                'subject' => 'طلب إرجاع منتج تالف',
                'description' => 'Package arrived damaged in Giza. Requesting return within 14-day window.',
                'status' => SupportTicketStatus::RESOLVED,
                'priority' => SupportTicketPriority::NORMAL,
            ],
        ];

        $created = 0;

        foreach ($tenants as $tenant) {
            $user = User::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->first(['id']);

            foreach ($samples as $sample) {
                $payload = [
                    'tenant_id' => $tenant->id,
                    'subject' => $sample['subject'],
                    'description' => $sample['description'],
                    'status' => $sample['status'],
                    'priority' => $sample['priority'],
                ];

                if ($user !== null) {
                    $payload['creator_type'] = User::class;
                    $payload['creator_id'] = $user->id;
                }

                $ticket = SupportTicket::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'subject' => $sample['subject'],
                    ],
                    $payload
                );

                if ($ticket->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('SupportTicketSeeder', [
            'Tickets created' => $created,
            'Tickets in DB' => SupportTicket::withoutGlobalScopes()->count(),
        ]);
    }
}
