<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

/** Issues the immutable accounting correction created after a refund settles. */
class CreditNoteSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(CreditNoteServiceInterface $creditNoteService): void
    {
        $refunds = Refund::withoutGlobalScopes()
            ->where('status', RefundStatus::SUCCEEDED)
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get();
        $created = 0;
        $existing = 0;

        foreach ($refunds as $refund) {
            $alreadyIssued = CreditNote::withoutGlobalScopes()
                ->where('refund_id', $refund->id)
                ->exists();

            $creditNoteService->issueForRefund($refund);
            $alreadyIssued ? $existing++ : $created++;
        }

        $this->seedStatistics('CreditNoteSeeder', [
            'Settled refunds covered' => $refunds->count(),
            'Credit notes created' => $created,
            'Credit notes already present' => $existing,
            'Credit notes in database' => CreditNote::withoutGlobalScopes()->count(),
        ]);
    }
}
