<?php

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Core\App\Models\SupportTicket;
use Modules\User\App\Models\User;

class SupportTicketSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::take(5)->get();
        $admins = Admin::take(3)->get();

        if ($users->isEmpty()) {
            $this->command->warn('No users found. Please seed users first.');
            $this->seedStatistics('SupportTicketSeeder', [
                'Status' => 'skipped - no users',
            ]);

            return;
        }

        $reviewingAdmin = $admins->first();
        $resolvedAdmin = $admins->skip(1)->first() ?? $admins->first();
        $rejectedAdmin = $admins->skip(2)->first() ?? $admins->first();

        $examples = [
            [
                'description' => 'I need help updating my account profile information.',
                'status' => SupportTicketStatus::SUBMITTED,
                'user' => $users->get(0),
            ],
            [
                'description' => 'I cannot access my order history from the customer account area.',
                'status' => SupportTicketStatus::SUBMITTED,
                'user' => $users->get(1) ?? $users->first(),
            ],
            [
                'description' => 'I want to report a payment issue. The transaction was submitted but not reflected on my account.',
                'status' => SupportTicketStatus::REVIEWING,
                'user' => $users->get(2) ?? $users->first(),
                'reviewed_by' => $reviewingAdmin?->id,
                'reviewed_at' => now()->subDays(2),
            ],
            [
                'description' => 'I had an issue changing my password, but it has been resolved now.',
                'status' => SupportTicketStatus::RESOLVED,
                'user' => $users->get(3) ?? $users->first(),
                'response' => 'Your password issue has been resolved. Please contact support again if you need more help.',
                'reviewed_by' => $resolvedAdmin?->id,
                'reviewed_at' => now()->subDays(4),
            ],
            [
                'description' => 'I want a refund for a completed purchase outside the configured refund window.',
                'status' => SupportTicketStatus::REJECTED,
                'user' => $users->get(4) ?? $users->first(),
                'response' => 'This request is outside the configured refund policy window.',
                'reviewed_by' => $rejectedAdmin?->id,
                'reviewed_at' => now()->subDays(5),
            ],
        ];

        $tickets = [];
        foreach ($examples as $index => $example) {
            $user = $example['user'];
            if (! $user) {
                continue;
            }

            $tickets[] = [
                'description' => $example['description'],
                'status' => $example['status']->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
                'image' => null,
                'response' => $example['response'] ?? null,
                'reviewed_by' => $example['reviewed_by'] ?? null,
                'reviewed_at' => $example['reviewed_at'] ?? null,
                'created_at' => now()->subDays(5 + $index),
                'updated_at' => now()->subDays(5 + $index),
            ];
        }

        foreach ($tickets as $ticket) {
            SupportTicket::create($ticket);
        }

        $this->command->info('Support tickets seeded successfully.');

        $this->seedStatistics('SupportTicketSeeder', [
            'Ticket payloads inserted this run' => count($tickets),
            'Rows in support_tickets' => SupportTicket::count(),
        ]);
    }
}
