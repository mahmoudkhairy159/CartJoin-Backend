<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use RuntimeException;

final class MigrateLegacyGiftCardsCommand extends Command
{
    protected $signature = 'gift-card:migrate-legacy {--tenant= : Required tenant id} {--dry-run : Report aggregate outcomes without writing} {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Securely project or quarantine legacy GiftCard scaffold rows without exposing raw codes.';

    public function handle(): int
    {
        $tenantId = (int) $this->option('tenant');
        if ($tenantId < 1) {
            $this->components->error('The --tenant option is required and must be a positive integer.');

            return self::FAILURE;
        }

        if (! Schema::hasColumns('gift_cards', ['public_id', 'code_digest', 'legacy_quarantined_at'])) {
            $this->components->error('Run the GiftCard secure-schema migrations first.');

            return self::FAILURE;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $counts = ['eligible' => 0, 'migrated' => 0, 'quarantined' => 0, 'skipped' => 0];

        DB::table('gift_cards')
            ->where('tenant_id', $tenantId)
            ->whereNull('card_type')->whereNull('code_digest')
            ->whereNull('legacy_quarantined_at')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($cards) use (&$counts, $tenantId): void {
                foreach ($cards as $card) {
                    $reason = $this->quarantineReason($card);

                    if ($reason !== null) {
                        $counts['quarantined']++;
                        if (! $this->option('dry-run')) {
                            DB::table('gift_cards')->where('tenant_id', $tenantId)->where('id', $card->id)->update([
                                'legacy_quarantined_at' => now(),
                                'legacy_quarantine_reason' => $reason,
                                'lifecycle_status' => GiftCardStatus::SUSPENDED->value,
                                'updated_at' => now(),
                            ]);
                        }

                        continue;
                    }

                    $counts['eligible']++;
                    if ($this->option('dry-run')) {
                        continue;
                    }

                    DB::transaction(function () use ($card, &$counts, $tenantId): void {
                        $locked = DB::table('gift_cards')->where('tenant_id', $tenantId)->where('id', $card->id)->lockForUpdate()->first();
                        if ($locked === null || $locked->code_digest !== null || $locked->legacy_quarantined_at !== null) {
                            $counts['skipped']++;

                            return;
                        }

                        $normalized = $this->normalize((string) $locked->code);
                        DB::table('gift_cards')->where('tenant_id', $tenantId)->where('id', $locked->id)->update([
                            'public_id' => (string) Str::uuid(),
                            'card_type' => GiftCardType::PURCHASED->value,
                            'code_digest' => $this->digest((int) $locked->tenant_id, $normalized),
                            'code_prefix' => substr($normalized, 0, 4),
                            'code_last_four' => substr($normalized, -4),
                            'lifecycle_status' => $this->mapStatus((int) $locked->status),
                            'activated_at' => (int) $locked->status === 1 ? ($locked->created_at ?? now()) : null,
                            'updated_at' => now(),
                        ]);

                        if (bccomp((string) $locked->current_balance, '0.00', 2) > 0) {
                            DB::table('gift_card_transactions')->insert([
                                'tenant_id' => $locked->tenant_id,
                                'gift_card_id' => $locked->id,
                                'currency_id' => $locked->currency_id,
                                'type' => 1,
                                'entry_type' => GiftCardTransactionType::ACTIVATION_CREDIT->value,
                                'amount' => $locked->current_balance,
                                'balance_before' => '0.00',
                                'balance_after' => $locked->current_balance,
                                'idempotency_key' => 'legacy-opening:'.$locked->id,
                                'source_event_key' => 'legacy-opening:'.$locked->id,
                                'effective_at' => $locked->created_at ?? now(),
                                'created_at' => now(),
                            ]);
                        }

                        $counts['migrated']++;
                    }, 3);
                }
            });

        $this->table(['Outcome', 'Rows'], collect($counts)->map(fn (int $count, string $name): array => [$name, $count])->values()->all());
        $this->components->info($this->option('dry-run') ? 'Dry run complete; no rows were changed.' : 'Legacy GiftCard projection complete.');

        return self::SUCCESS;
    }

    private function quarantineReason(object $card): ?string
    {
        if ((int) $card->type !== 1) {
            return 'legacy_type_owned_by_another_module';
        }

        if ($card->currency_id === null || trim((string) $card->code) === '') {
            return 'missing_required_source_data';
        }

        if (bccomp((string) $card->initial_balance, '0.00', 2) < 0 || bccomp((string) $card->current_balance, '0.00', 2) < 0) {
            return 'invalid_negative_balance';
        }

        return null;
    }

    private function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', trim($code)));
    }

    private function digest(int $tenantId, string $normalizedCode): string
    {
        $key = (string) config('giftcard.code_digest_key', config('app.key'));
        if ($key === '') {
            throw new RuntimeException('GiftCard code digest key is not configured.');
        }

        return hash_hmac('sha256', $tenantId.'|'.$normalizedCode, $key);
    }

    private function mapStatus(int $legacyStatus): int
    {
        return match ($legacyStatus) {
            1 => GiftCardStatus::ACTIVE->value,
            2 => GiftCardStatus::DEPLETED->value,
            3 => GiftCardStatus::EXPIRED->value,
            4 => GiftCardStatus::CANCELLED->value,
            default => GiftCardStatus::SUSPENDED->value,
        };
    }
}
