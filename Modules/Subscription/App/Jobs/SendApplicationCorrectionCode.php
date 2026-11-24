<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Services\SmsMisrOtpSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Models\MerchantApplication;

final class SendApplicationCorrectionCode implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $applicationId, public readonly string $challenge, private readonly string $code)
    {
        $this->onQueue('critical');
    }

    public function handle(SmsMisrOtpSender $sender): void
    {
        $application = MerchantApplication::query()->find($this->applicationId);
        if ($application?->status === ApplicationStatus::CHANGES_REQUESTED && $application->correction_challenge === $this->challenge
            && $application->correction_expires_at !== null && Carbon::parse($application->correction_expires_at)->isFuture()) {
            $sender->send($application->phone, $this->code);
        }
    }
}
