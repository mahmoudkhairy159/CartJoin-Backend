<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Faqs\App\Models\Faq;

final class TenancyProbeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(): void
    {
        Faq::query()->create(['is_active' => 1, 'sort_order' => 0]);
    }
}
