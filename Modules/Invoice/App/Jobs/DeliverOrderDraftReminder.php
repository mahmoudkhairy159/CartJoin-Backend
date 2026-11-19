<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Invoice\App\Contracts\OrderDraftServiceInterface;
use Modules\Tenant\App\Models\Tenant;

final class DeliverOrderDraftReminder implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $tenantId, public readonly int $reminderId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->reminderId;
    }

    public function handle(TenantContextInterface $context, OrderDraftServiceInterface $drafts): void
    {
        $tenant = Tenant::withoutActiveScope()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        // Deliberately record suppression even if the store became inactive after scheduling.
        $context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
            fn () => $drafts->deliverReminder($this->tenantId, $this->reminderId));
    }
}
