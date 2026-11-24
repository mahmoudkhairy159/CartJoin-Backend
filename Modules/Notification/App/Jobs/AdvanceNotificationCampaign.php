<?php

declare(strict_types=1);

namespace Modules\Notification\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;

final class AdvanceNotificationCampaign implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(private readonly int $campaignId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return (string) $this->campaignId;
    }

    public function handle(NotificationCampaignServiceInterface $campaigns): void
    {
        $campaigns->advanceCampaign($this->campaignId);
    }
}
