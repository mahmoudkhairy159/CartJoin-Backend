<?php

declare(strict_types=1);

namespace Modules\Auth\App\Console;

use Illuminate\Console\Command;
use Modules\Auth\App\Services\User\CustomerVerificationEmailOutbox;

final class ReadCustomerVerificationEmail extends Command
{
    protected $signature = 'auth:read-test-customer-email {email : Local demo identity}';

    protected $description = 'Read the private five-minute simulated customer verification email; local/testing only.';

    public function handle(CustomerVerificationEmailOutbox $outbox): int
    {
        if (! $outbox->enabled()) {
            $this->error('The local verification email outbox is disabled.');

            return self::FAILURE;
        }
        $message = $outbox->read((string) $this->argument('email'));
        if ($message === null) {
            $this->warn('No unexpired test message exists.');

            return self::FAILURE;
        }
        $this->warn('SIMULATION ONLY — no email was sent. Never include this output in guides or screenshots.');
        $this->line($message['message']);

        return self::SUCCESS;
    }
}
