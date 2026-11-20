<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;

final readonly class GiftCardSecurityService
{
    private const RULES = [
        'proof_failure_velocity',
        'redemption_velocity',
        'issuance_concentration',
        'privileged_change',
        'purchase_reversal',
    ];

    public function __construct(private GiftCardOperationsRepository $repository, private GiftCardCaseService $cases) {}

    public function assertProofAllowed(int $tenantId, ?int $userId, ?string $ip, string $operation): void
    {
        $network = $this->networkFingerprint($tenantId, $ip);
        $prefix = 'gift-card:proof:'.$tenantId;
        $limits = [$prefix => $this->setting('tenant_attempts_per_minute', 180)];
        if ($userId !== null) {
            $limits[$prefix.':buyer:'.$userId] = max(1, (int) config('giftcard.proof_attempts_per_minute', 10));
        }
        if ($network !== null) {
            $limits[$prefix.':network:'.$network] = $this->setting('network_attempts_per_minute', 30);
        }

        $limited = false;
        $wait = 1;
        foreach ($limits as $key => $limit) {
            if (RateLimiter::increment($key, 60) > $limit) {
                $wait = max($wait, RateLimiter::availableIn($key));
                $limited = true;
            }
        }
        if ($limited) {
            $this->recordProof($tenantId, $userId, $ip, $operation, 'limited');
            abort(429, __('giftcard::app.proof_throttled'), ['Retry-After' => (string) $wait]);
        }
    }

    public function recordProof(int $tenantId, ?int $userId, ?string $ip, string $operation, string $outcome, ?string $cardPublicId = null): void
    {
        if (! in_array($operation, ['validate', 'apply', 'claim'], true) || ! in_array($outcome, ['accepted', 'rejected', 'limited'], true)) {
            return;
        }
        $event = [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'network_fingerprint' => $this->networkFingerprint($tenantId, $ip),
            'card_public_id' => $cardPublicId !== null && Str::isUuid($cardPublicId) ? $cardPublicId : null,
            'operation' => $operation,
            'outcome' => $outcome,
            'occurred_at' => now(),
        ];
        $persist = static function () use ($event): void {
            try {
                DB::table('gift_card_proof_events')->insert($event);
            } catch (\Throwable $exception) {
                // Telemetry failure must not reverse or reveal the result of checkout or proof.
                logger()->warning('Gift-card proof telemetry could not be stored.', [
                    'tenant_id' => $event['tenant_id'],
                    'exception_type' => $exception::class,
                ]);
            }
        };
        $connection = DB::connection();
        if ($connection->transactionLevel() === 0) {
            $persist();

            return;
        }
        $connection->afterCommit($persist);
        $connection->afterRollBack($persist);
    }

    public function recordSignal(int $tenantId, string $rule, string $subject, array $evidence, string $severity = 'high'): void
    {
        if (! in_array($rule, self::RULES, true)) {
            throw new \InvalidArgumentException('Unrecognized gift-card security rule.');
        }
        $level = match ($severity) {
            'low' => GiftCardCaseSeverity::LOW,
            'medium' => GiftCardCaseSeverity::MEDIUM,
            'high' => GiftCardCaseSeverity::HIGH,
            default => throw new \InvalidArgumentException('Unrecognized gift-card security severity.'),
        };
        $payload = $this->safeEvidence($evidence);
        $persist = function () use ($tenantId, $rule, $subject, $payload, $level): void {
            $this->cases->detect($tenantId, GiftCardCaseKind::SECURITY, $level, [
                'rule' => $rule,
                'subject' => $subject,
                'evidence' => $payload,
            ]);
        };
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($persist);

            return;
        }
        $persist();
    }

    public function scan(int $tenantId): void
    {
        $now = now();
        $recentFailures = $this->repository->source('gift_card_proof_events', $tenantId)
            ->whereIn('outcome', ['rejected', 'limited'])->where('occurred_at', '>=', $now->copy()->subMinutes(15));
        foreach (['user_id', 'network_fingerprint'] as $subjectKey) {
            foreach ((clone $recentFailures)->whereNotNull($subjectKey)
                ->select($subjectKey)->selectRaw('COUNT(*) AS attempts, MAX(id) AS event_id')
                ->groupBy($subjectKey)->havingRaw('COUNT(*) >= ?', [$this->setting('failed_proofs_per_window', 12)])->cursor() as $row) {
                $this->recordSignal($tenantId, 'proof_failure_velocity', $subjectKey.':'.$row->{$subjectKey}, [
                    'count' => (int) $row->attempts,
                    'event_id' => (int) $row->event_id,
                    'actor_id' => $subjectKey === 'user_id' ? (int) $row->user_id : null,
                ]);
            }
        }
        $tenantFailures = (clone $recentFailures)->selectRaw('COUNT(*) AS attempts, MAX(id) AS event_id')->first();
        if ((int) $tenantFailures->attempts >= $this->setting('failed_proofs_per_tenant_window', 60)) {
            $this->recordSignal($tenantId, 'proof_failure_velocity', 'tenant:'.$tenantId, [
                'count' => (int) $tenantFailures->attempts,
                'event_id' => (int) $tenantFailures->event_id,
            ]);
        }

        $movements = DB::table('gift_card_transactions as t')->join('gift_cards as c', function ($join): void {
            $join->on('c.id', '=', 't.gift_card_id')->on('c.tenant_id', '=', 't.tenant_id');
        })->where('t.tenant_id', $tenantId)->whereNull('c.legacy_quarantined_at')
            ->where('t.created_at', '>=', $now->copy()->subHour());

        foreach ((clone $movements)->where('t.entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value)
            ->select('c.public_id', 'c.currency_id')->selectRaw('COUNT(*) AS uses, MAX(t.id) AS event_id')
            ->groupBy('c.public_id', 'c.currency_id')->havingRaw('COUNT(*) >= ?', [$this->setting('redemptions_per_hour', 8)])->cursor() as $row) {
            if ($row->public_id !== null) {
                $this->recordSignal($tenantId, 'redemption_velocity', 'card:'.$row->public_id, [
                    'card_public_id' => $row->public_id, 'currency_id' => (int) $row->currency_id,
                    'count' => (int) $row->uses, 'event_id' => (int) $row->event_id,
                ]);
            }
        }

        foreach ((clone $movements)->whereIn('t.entry_type', [GiftCardTransactionType::COMPENSATORY_CREDIT->value, GiftCardTransactionType::ACTIVATION_CREDIT->value])
            ->select('c.currency_id')->selectRaw('COUNT(*) AS issues, MAX(t.id) AS event_id')
            ->groupBy('c.currency_id')->havingRaw('COUNT(*) >= ?', [$this->setting('issuance_per_hour', 20)])->cursor() as $row) {
            $this->recordSignal($tenantId, 'issuance_concentration', 'currency:'.$row->currency_id, [
                'currency_id' => (int) $row->currency_id, 'count' => (int) $row->issues, 'event_id' => (int) $row->event_id,
            ], 'medium');
        }

        foreach ((clone $movements)->whereIn('t.entry_type', [
            GiftCardTransactionType::ADJUSTMENT_CREDIT->value,
            GiftCardTransactionType::ADJUSTMENT_DEBIT->value,
            GiftCardTransactionType::CANCELLATION_DEBIT->value,
        ])->where(fn ($query) => $query->where('t.entry_type', '!=', GiftCardTransactionType::CANCELLATION_DEBIT->value)
            ->orWhereNotNull('t.actor_id'))->select('t.id', 't.amount', 't.actor_id', 'c.public_id', 'c.currency_id')
            ->lazyById(100, 't.id', 'id') as $row) {
            if ($row->public_id !== null) {
                $this->recordSignal($tenantId, 'privileged_change', 'transaction:'.$row->id, [
                    'card_public_id' => $row->public_id, 'currency_id' => (int) $row->currency_id,
                    'actor_id' => $row->actor_id, 'event_id' => (int) $row->id, 'amount' => (string) $row->amount,
                ], 'medium');
            }
        }

        $this->repository->source('gift_card_proof_events', $tenantId)
            ->where('occurred_at', '<', $now->copy()->subDays($this->setting('proof_retention_days', 14)))->delete();
    }

    public function migrationStatus(?int $tenantId = null): array
    {
        $cards = DB::table('gift_cards')->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId));
        $legacyColumn = Schema::hasColumn('gift_cards', 'code');
        $rawCount = $legacyColumn ? (clone $cards)->whereNotNull('code')->where('code', '!=', '')->count() : 0;

        return [
            'quarantined_cards' => (clone $cards)->whereNotNull('legacy_quarantined_at')->count(),
            'raw_code_fields_pending_cleanup' => $rawCount > 0,
            'raw_code_rows_pending_cleanup' => $rawCount,
            'legacy_column_present' => $legacyColumn,
            'checked_at' => now()->toISOString(),
        ];
    }

    private function setting(string $key, int $default): int
    {
        return max(1, (int) config('giftcard.operations.'.$key, $default));
    }

    private function networkFingerprint(int $tenantId, ?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return hash_hmac('sha256', $tenantId.'|'.$ip, (string) config('app.key'));
    }

    private function safeEvidence(array $evidence): array
    {
        $safe = [];
        foreach (['currency_id', 'order_id', 'payment_id', 'refund_id', 'actor_id', 'count', 'event_id'] as $name) {
            if (isset($evidence[$name]) && filter_var($evidence[$name], FILTER_VALIDATE_INT) !== false) {
                $safe[$name] = (int) $evidence[$name];
            }
        }
        if (is_string($evidence['card_public_id'] ?? null) && Str::isUuid($evidence['card_public_id'])) {
            $safe['card_public_id'] = $evidence['card_public_id'];
        }
        if (is_string($evidence['amount'] ?? null) && preg_match('/^-?\d{1,8}(?:\.\d{1,2})?$/D', $evidence['amount']) === 1) {
            $safe['amount'] = bcadd($evidence['amount'], '0', 2);
        }

        return $safe;
    }
}
