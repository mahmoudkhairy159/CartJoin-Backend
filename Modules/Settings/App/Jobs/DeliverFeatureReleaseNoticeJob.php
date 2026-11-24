<?php

declare(strict_types=1);

namespace Modules\Settings\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;

final class DeliverFeatureReleaseNoticeJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $noticeId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return (string) $this->noticeId;
    }

    public function handle(FeatureReleaseOperationsInterface $operations): void
    {
        $operations->deliverNotice($this->noticeId);
    }

    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
