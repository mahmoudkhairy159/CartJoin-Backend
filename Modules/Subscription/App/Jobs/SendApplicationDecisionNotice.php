<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Modules\Subscription\App\Models\MerchantApplication;

final class SendApplicationDecisionNotice implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $applicationId, public readonly int $revision)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $application = MerchantApplication::query()->where('revision', $this->revision)->find($this->applicationId);
        if (config('subscription.application_email_enabled') && filter_var($application?->email ?? '', FILTER_VALIDATE_EMAIL)) {
            Mail::raw(
                "Your CartJoin application has an update. Open the application status page using your original reference and phone.\n"
                ."يوجد تحديث لطلب كارت جوين. افتح صفحة حالة الطلب باستخدام المرجع الأصلي ورقم الهاتف.",
                fn ($message) => $message->to($application->email)->subject('CartJoin application update'),
            );
        }
    }
}
