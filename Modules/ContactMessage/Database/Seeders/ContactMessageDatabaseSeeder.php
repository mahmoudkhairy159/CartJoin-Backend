<?php

namespace Modules\ContactMessage\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;
use Modules\ContactMessage\App\Models\ContactMessage;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class ContactMessageDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::query()->whereNotNull('tenant_id')->first();
        $tenantId = $user?->tenant_id ?? Tenant::query()->value('id');

        if ($tenantId === null) {
            $this->command?->warn('No tenants found. Skipping contact message seeder.');

            return;
        }

        $samples = [
            [
                'name' => 'John Doe',
                'email' => 'john.doe@example.com',
                'phone' => '+10000000001',
                'subject' => 'Order inquiry',
                'message' => 'I have a question about my recent order.',
                'status' => ContactMessageStatus::NEW,
            ],
            [
                'name' => 'Jane Smith',
                'email' => 'jane.smith@example.com',
                'phone' => '+10000000002',
                'subject' => 'Refund request',
                'message' => 'I would like to request a refund for a defective product.',
                'status' => ContactMessageStatus::IN_REVIEW,
            ],
            [
                'name' => 'Anonymous User',
                'email' => null,
                'phone' => '+10000000003',
                'subject' => 'General feedback',
                'message' => 'The website is great, but checkout could be faster.',
                'status' => ContactMessageStatus::REPLIED,
            ],
        ];

        foreach ($samples as $sample) {
            ContactMessage::create(array_merge($sample, [
                'tenant_id' => $tenantId,
                'user_id' => $user?->id,
            ]));
        }
    }
}
