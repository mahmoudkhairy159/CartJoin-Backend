<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GiftCard\App\Services\GiftCardCodeService;

final class ScrubLegacyGiftCardCodesCommand extends Command
{
    protected $signature = 'gift-card:scrub-legacy-codes
        {--tenant= : Tenant ID}
        {--execute : Clear eligible plaintext fields}
        {--include-reviewed-quarantine : Include quarantined rows after finance review}';

    protected $description = 'Verify legacy gift card projection and clear eligible plaintext values without displaying them.';

    public function handle(GiftCardCodeService $codes): int
    {
        $tenantId = filter_var($this->option('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($tenantId === false) {
            $this->error('Pass a valid tenant ID.');

            return self::FAILURE;
        }
        if (! Schema::hasColumn('gift_cards', 'code')) {
            return self::SUCCESS;
        }
        $counts = ['eligible' => 0, 'quarantine-pending' => 0, 'reconciliation-pending' => 0, 'cleared' => 0];
        DB::table('gift_cards')->where('tenant_id', $tenantId)->whereNotNull('code')
            ->select('id')->chunkById(100, function ($rows) use ($tenantId, $codes, &$counts): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($tenantId, $row, $codes, &$counts): void {
                        $query = DB::table('gift_cards')->where('tenant_id', $tenantId)->where('id', $row->id);
                        $card = (clone $query)->whereNotNull('code')->lockForUpdate()->first();
                        if ($card === null) {
                            return;
                        }
                        if ($card->legacy_quarantined_at !== null) {
                            if (! $this->option('include-reviewed-quarantine')) {
                                $counts['quarantine-pending']++;

                                return;
                            }
                        } else {
                            $ledgerBalance = DB::table('gift_card_transactions')->where('tenant_id', $tenantId)
                                ->where('gift_card_id', $row->id)->sum('amount');
                            if ($card->code_digest === null || ! hash_equals($card->code_digest, $codes->digest($tenantId, $card->code, (int) $card->code_digest_version))
                                || bccomp((string) $card->current_balance, (string) $ledgerBalance, 2) !== 0) {
                                $counts['reconciliation-pending']++;

                                return;
                            }
                        }
                        $counts['eligible']++;
                        if ($this->option('execute')) {
                            $query->update(['code' => null]);
                            $counts['cleared']++;
                        }
                    }, 3);
                }
            });
        $this->table(['Outcome', 'Rows'], collect($counts)->map(fn (int $count, string $key) => [$key, $count])->values()->all());

        return $counts['quarantine-pending'] + $counts['reconciliation-pending'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
