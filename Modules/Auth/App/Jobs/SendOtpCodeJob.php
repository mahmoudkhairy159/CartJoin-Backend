<?php

declare(strict_types=1);

namespace Modules\Auth\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Modules\Auth\App\Emails\OtpMail;

class SendOtpCodeJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly mixed $user,
        protected string $otpCode
    ) {}

    public function handle(): void
    {
        Mail::to($this->user->email)->send(new OtpMail($this->otpCode));
    }
}
