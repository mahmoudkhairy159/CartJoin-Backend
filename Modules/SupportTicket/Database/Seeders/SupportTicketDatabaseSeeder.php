<?php

namespace Modules\SupportTicket\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class SupportTicketDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::query()->whereNotNull('tenant_id')->first();
        $tenantId = $user?->tenant_id ?? Tenant::query()->value('id');

        if ($tenantId === null) {
            $this->command?->warn('No tenants found. Skipping support ticket seeder.');

            return;
        }

        $samples = [
            [
                'subject' => 'Cannot access my account',
                'description' => 'I am unable to log in to my account since this morning.',
                'status' => SupportTicketStatus::SUBMITTED,
                'priority' => SupportTicketPriority::HIGH,
            ],
            [
                'subject' => 'Payment failed but amount deducted',
                'description' => 'My payment was declined however the amount was deducted from my card.',
                'status' => SupportTicketStatus::REVIEWING,
                'priority' => SupportTicketPriority::URGENT,
            ],
            [
                'subject' => 'Feature request: dark mode',
                'description' => 'It would be great to have a dark mode option in the app.',
                'status' => SupportTicketStatus::RESOLVED,
                'priority' => SupportTicketPriority::LOW,
            ],
        ];

        foreach ($samples as $sample) {
            $payload = array_merge($sample, ['tenant_id' => $tenantId]);

            if ($user) {
                $payload['creator_type'] = User::class;
                $payload['creator_id'] = $user->id;
            }

            SupportTicket::create($payload);
        }
    }
}
