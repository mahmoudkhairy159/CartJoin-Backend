<?php

declare(strict_types=1);

namespace Modules\Auth\App\Console;

use Illuminate\Console\Command;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;

final class PruneCustomerVerificationChallenges extends Command
{
    protected $signature = 'auth:prune-customer-challenges';

    protected $description = 'Remove customer verification challenges expired for more than one day.';

    public function handle(CustomerRegistrationServiceInterface $service): int
    {
        $this->info('Expired customer verification challenges removed: '.$service->pruneExpired());

        return self::SUCCESS;
    }
}
