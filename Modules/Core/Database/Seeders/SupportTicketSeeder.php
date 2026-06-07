<?php

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Core\App\Models\SupportTicket;
use Modules\Driver\App\Models\Driver;
use Modules\User\App\Models\User;

class SupportTicketSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get users and drivers
        $users = User::take(5)->get();
        $drivers = Driver::take(5)->get();
        $admins = Admin::take(3)->get();

        if ($users->isEmpty() && $drivers->isEmpty()) {
            $this->command->warn('No users or drivers found. Please seed users and drivers first.');
            $this->seedStatistics('SupportTicketSeeder', [
                'Status' => 'skipped — no users or drivers',
            ]);

            return;
        }

        $tickets = [];

        // Create tickets with SUBMITTED status (from users)
        foreach ($users->take(3) as $index => $user) {
            $tickets[] = [
                'description' => 'I need help with my account settings. I cannot update my profile information.',
                'status' => SupportTicketStatus::SUBMITTED->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
                'image' => null,
                'response' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'created_at' => now()->subDays(5 + $index),
                'updated_at' => now()->subDays(5 + $index),
            ];
        }

        // Create tickets with SUBMITTED status (from drivers)
        foreach ($drivers->take(2) as $index => $driver) {
            $tickets[] = [
                'description' => 'I am having issues with the app navigation. The map is not loading correctly.',
                'status' => SupportTicketStatus::SUBMITTED->value,
                'created_by_type' => Driver::class,
                'created_by_id' => $driver->id,
                'image' => null,
                'response' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'created_at' => now()->subDays(4 + $index),
                'updated_at' => now()->subDays(4 + $index),
            ];
        }

        // Create tickets with REVIEWING status
        $reviewingAdmin = $admins->first();
        foreach ($users->skip(3)->take(2) as $index => $user) {
            $tickets[] = [
                'description' => 'I want to report a bug in the payment system. Transactions are not being processed correctly.',
                'status' => SupportTicketStatus::REVIEWING->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
                'image' => null,
                'response' => null,
                'reviewed_by' => $reviewingAdmin?->id,
                'reviewed_at' => now()->subDays(3 + $index),
                'created_at' => now()->subDays(3 + $index),
                'updated_at' => now()->subDays(3 + $index),
            ];
        }

        foreach ($drivers->skip(2)->take(2) as $index => $driver) {
            $tickets[] = [
                'description' => 'My vehicle information needs to be updated. The license plate number is incorrect.',
                'status' => SupportTicketStatus::REVIEWING->value,
                'created_by_type' => Driver::class,
                'created_by_id' => $driver->id,
                'image' => null,
                'response' => null,
                'reviewed_by' => $reviewingAdmin?->id,
                'reviewed_at' => now()->subDays(2 + $index),
                'created_at' => now()->subDays(2 + $index),
                'updated_at' => now()->subDays(2 + $index),
            ];
        }

        // Create tickets with RESOLVED status
        $resolvedAdmin = $admins->skip(1)->first() ?? $admins->first();
        foreach ($users->take(2) as $index => $user) {
            $tickets[] = [
                'description' => 'I had an issue with booking a trip, but it has been resolved now. Thank you for your help!',
                'status' => SupportTicketStatus::RESOLVED->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
                'image' => null,
                'response' => 'Thank you for contacting us. We have resolved your booking issue. If you have any further questions, please let us know.',
                'reviewed_by' => $resolvedAdmin?->id,
                'reviewed_at' => now()->subDays(7 + $index),
                'created_at' => now()->subDays(10 + $index),
                'updated_at' => now()->subDays(7 + $index),
            ];
        }

        foreach ($drivers->take(2) as $index => $driver) {
            $tickets[] = [
                'description' => 'I needed help with route optimization. The issue has been fixed.',
                'status' => SupportTicketStatus::RESOLVED->value,
                'created_by_type' => Driver::class,
                'created_by_id' => $driver->id,
                'image' => null,
                'response' => 'We have updated the route optimization algorithm. Your routes should now be more efficient. Please test and let us know if you need further assistance.',
                'reviewed_by' => $resolvedAdmin?->id,
                'reviewed_at' => now()->subDays(6 + $index),
                'created_at' => now()->subDays(9 + $index),
                'updated_at' => now()->subDays(6 + $index),
            ];
        }

        // Create tickets with REJECTED status
        $rejectedAdmin = $admins->skip(2)->first() ?? $admins->first();
        foreach ($users->skip(2)->take(1) as $index => $user) {
            $tickets[] = [
                'description' => 'I want to request a refund for a cancelled trip.',
                'status' => SupportTicketStatus::REJECTED->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
                'image' => null,
                'response' => 'We apologize, but according to our refund policy, trips cancelled less than 24 hours before departure are not eligible for a full refund. However, we can offer you a credit for future trips.',
                'reviewed_by' => $rejectedAdmin?->id,
                'reviewed_at' => now()->subDays(8 + $index),
                'created_at' => now()->subDays(12 + $index),
                'updated_at' => now()->subDays(8 + $index),
            ];
        }

        foreach ($drivers->skip(4)->take(1) as $index => $driver) {
            $tickets[] = [
                'description' => 'I want to change my assigned vehicle.',
                'status' => SupportTicketStatus::REJECTED->value,
                'created_by_type' => Driver::class,
                'created_by_id' => $driver->id,
                'image' => null,
                'response' => 'Vehicle assignments are managed by the fleet management team. Please contact your supervisor for vehicle change requests. This ticket cannot be processed through the support system.',
                'reviewed_by' => $rejectedAdmin?->id,
                'reviewed_at' => now()->subDays(7 + $index),
                'created_at' => now()->subDays(11 + $index),
                'updated_at' => now()->subDays(7 + $index),
            ];
        }

        // Insert all tickets
        foreach ($tickets as $ticket) {
            SupportTicket::create($ticket);
        }

        $this->command->info('Support tickets seeded successfully!');

        $this->seedStatistics('SupportTicketSeeder', [
            'Ticket payloads inserted this run' => count($tickets),
            'Rows in support_tickets' => SupportTicket::count(),
        ]);
    }
}

