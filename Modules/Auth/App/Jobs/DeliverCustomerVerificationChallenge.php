<?php

declare(strict_types=1);

namespace Modules\Auth\App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Auth\App\Contracts\User\CustomerRegistrationServiceInterface;

final class DeliverCustomerVerificationChallenge implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public ?string $issuanceId = null;

    public function __construct(public readonly int $challengeId, ?string $issuanceId = null)
    {
        $this->issuanceId = $issuanceId;
        $this->onQueue('critical');
    }

    public function handle(CustomerRegistrationServiceInterface $service): void
    {
        // Older queued messages have no issuance ID and must not deliver a newer challenge.
        if ($this->issuanceId !== null || $this->job === null) {
            $service->deliver($this->challengeId, $this->issuanceId);
        }
    }
}
