<?php

declare(strict_types=1);

namespace Modules\Notification\App\Console;

use Illuminate\Console\Command;
use Modules\Notification\App\Contracts\SmsTransportInterface;

final class ReadTestSmsCommand extends Command
{
    protected $signature = 'notifications:read-test-sms {phone : Local demo recipient phone}';

    protected $description = 'Read a simulated SMS from the encrypted ten-minute local test outbox; never available in production.';

    public function handle(SmsTransportInterface $transport): int
    {
        if (! $transport->isTest()) {
            $this->error('The local test SMS adapter is disabled.');

            return self::FAILURE;
        }
        $message = $transport->readTestMessage((string) $this->argument('phone'));
        if ($message === null) {
            $this->warn('No unexpired test message exists.');

            return self::FAILURE;
        }
        $this->warn('SIMULATION ONLY — no SMS was sent. Do not include this output in guides or screenshots.');
        $this->line($message['message']);

        return self::SUCCESS;
    }
}
