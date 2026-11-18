<?php

declare(strict_types=1);

namespace Modules\Notification\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Retain a recipient-free dedup tombstone after the one-day test payload TTL. */
final class ExpireMarketingTestPayloads implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        // Infrastructure-only privacy cleanup must also work while a store is
        // suspended. Never return, decode or log recipient content here.
        app(TenantContextInterface::class)->central(function (): void {
            DB::table('marketing_test_acceptances')->where('expires_at', '<=', now())->whereNotNull('encrypted_payload')
                ->select('id')->orderBy('id')->chunkById(200, function ($rows): void {
                    DB::transaction(fn () => DB::table('marketing_test_acceptances')->whereIn('id', $rows->pluck('id'))
                        ->where('expires_at', '<=', now())->whereNotNull('encrypted_payload')->update(['encrypted_payload' => null]));
                });
        });
    }
}
