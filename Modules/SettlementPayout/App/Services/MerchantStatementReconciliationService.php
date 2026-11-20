<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\SettlementPayout\App\Contracts\MerchantLifecycleStatementReadInterface;
use Modules\SettlementPayout\App\Contracts\MerchantStatementEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Jobs\ReconcileMerchantStatement;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;

final readonly class MerchantStatementReconciliationService implements MerchantLifecycleStatementReadInterface, MerchantStatementReconciliationInterface
{
    public function __construct(private MerchantStatementEvidenceRepositoryInterface $records,
        private TenantContextInterface $context, private OrderOperationsReadInterface $orders) {}

    public function recordGenerated(Settlement $statement, array $sourceManifest): void
    {
        if (! $this->records->available() || $sourceManifest === []) {
            return;
        }
        $tenantId = (int) $statement->tenant_id;
        $this->scope($tenantId);
        $document = ['schema_version' => 2, 'calculation_hash' => $statement->calculation_hash,
            'currency_id' => (int) $statement->currency_id, 'gross_amount' => (string) $statement->gross_amount,
            'commission_amount' => (string) $statement->commission_amount, 'net_amount' => (string) $statement->net_amount,
            'sources' => $sourceManifest];
        $this->records->retainOrigin(['tenant_id' => $tenantId, 'vendor_id' => (int) $statement->vendor_id,
            'statement_id' => (int) $statement->id, 'expected_document' => json_encode($document, JSON_THROW_ON_ERROR),
            'recorded_at' => $this->stamp()]);
        // The retained origin is the durable retry registry. Queue transport
        // failure must not turn an already committed financial close into an
        // apparent failed request; the scheduled repair will dispatch it again.
        DB::afterCommit(static function () use ($tenantId, $statement): void {
            try {
                ReconcileMerchantStatement::dispatch($tenantId, (int) $statement->id);
            } catch (\Throwable $error) {
                Log::warning('Statement reconciliation dispatch awaits repair.', ['tenant_id' => $tenantId,
                    'statement_id' => (int) $statement->id, 'exception' => $error::class]);
            }
        });
    }

    public function matchesSourceManifest(Settlement $statement, Collection $lines): bool
    {
        $tenantId = (int) $statement->tenant_id;
        $this->scope($tenantId);
        $origin = $this->records->available() ? $this->records->origin($tenantId, (int) $statement->id) : null;
        if ($origin === null) {
            // Historical statements still use the original financial checks.
            return ! ($statement->settings_snapshot['source_manifest_required'] ?? false);
        }
        $expected = json_decode($origin->expected_document, true);
        if ((int) $origin->vendor_id !== (int) $statement->vendor_id || ($expected['schema_version'] ?? null) !== 2
            || ($expected['currency_id'] ?? null) !== (int) $statement->currency_id
            || ($expected['calculation_hash'] ?? null) !== $statement->calculation_hash
            || ! is_array($expected['sources'] ?? null) || count($expected['sources']) !== $lines->count()) {
            return false;
        }
        foreach (['gross_amount', 'commission_amount', 'net_amount'] as $field) {
            if (! is_numeric($expected[$field] ?? null) || SettlementMath::cmp((string) $expected[$field], (string) $statement->{$field}) !== 0) {
                return false;
            }
        }

        $manifest = array_column($expected['sources'], null, 'source_event_key');
        if (count($manifest) !== $lines->count()) {
            return false;
        }
        foreach ($lines as $line) {
            $source = $manifest[$line->source_event_key] ?? [];
            if (($source['source_type'] ?? null) !== $line->source_type
                || ($source['source_id'] ?? null) !== (int) $line->source_id
                || ($source['line_type'] ?? null) !== $line->line_type?->value
                || ! is_numeric($source['amount'] ?? null) || SettlementMath::cmp((string) $source['amount'], (string) $line->amount) !== 0
                || ($source['source_settlement_id'] ?? null) !== ($line->metadata['source_settlement_id'] ?? null)
                || ($source['payout_id'] ?? null) !== ($line->metadata['payout_id'] ?? null)
                || ($source['source_effective_at'] ?? null) !== ($line->metadata['source_effective_at'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function reconcile(int $tenantId, int $statementId): bool
    {
        $this->scope($tenantId);
        if (! $this->records->available()) {
            return false;
        }

        return DB::transaction(function () use ($tenantId, $statementId): bool {
            $statement = $this->records->statement($tenantId, $statementId);
            if ($statement === null || ! $statement->linesAreImmutable()) {
                return false;
            }
            if ($this->records->receipt($tenantId, $statementId) !== null) {
                return true;
            }
            $origin = $this->records->origin($tenantId, $statementId);
            if ($origin === null || (int) $origin->vendor_id !== (int) $statement->vendor_id) {
                return false;
            }
            $verificationTime = CarbonImmutable::now('UTC');
            if (CarbonImmutable::parse($origin->recorded_at, 'UTC')->gt($verificationTime)) {
                return false;
            }
            $expected = json_decode($origin->expected_document, true, 512, JSON_THROW_ON_ERROR);
            if (($expected['schema_version'] ?? null) !== 2 || ! is_array($expected['sources'] ?? null)) {
                return false;
            }
            $lines = $this->records->lines($tenantId, $statementId);
            if ($lines->count() !== count($expected['sources']) || $lines->isEmpty()) {
                return false;
            }
            $sum = '0.00';
            $gross = '0.00';
            $fee = '0.00';
            $hashLines = [];
            $orderIds = [];
            $carryIds = [];
            $manifest = array_column($expected['sources'], null, 'source_event_key');
            if (count($manifest) !== count($expected['sources'])) {
                return false;
            }
            foreach ($lines as $line) {
                $source = $manifest[$line->source_event_key] ?? null;
                if ($source === null || (int) $line->vendor_id !== (int) $origin->vendor_id
                    || (int) $line->currency_id !== (int) $expected['currency_id']
                    || (int) $line->currency_id !== (int) $statement->currency_id
                    || $source['source_type'] !== $line->source_type || (int) $source['source_id'] !== (int) $line->source_id
                    || (int) $source['line_type'] !== $line->line_type->value
                    || SettlementMath::cmp((string) $source['amount'], (string) $line->amount) !== 0) {
                    return false;
                }
                $amount = (string) $line->amount;
                if (($line->line_type === SettlementLineType::SALE && SettlementMath::cmp($amount, '0') < 0)
                    || ($line->source_type === 'commission' && SettlementMath::cmp($amount, '0') > 0)
                    || ($line->line_type === SettlementLineType::REFUND && SettlementMath::cmp($amount, '0') > 0)
                    || (in_array($line->source_type, ['payout_return', 'chargeback_reversal', 'seller_cod_refunded'], true) && SettlementMath::cmp($amount, '0') <= 0)
                    || (in_array($line->source_type, ['chargeback', 'seller_cod_collected'], true) && SettlementMath::cmp($amount, '0') >= 0)) {
                    return false;
                }
                $sum = SettlementMath::add($sum, $amount);
                if ($line->line_type === SettlementLineType::SALE) {
                    $gross = SettlementMath::add($gross, $amount);
                }
                if ($line->source_type === 'commission') {
                    $fee = SettlementMath::add($fee, bcmul($amount, '-1', 2));
                }
                $hashLines[] = ['source_event_key' => $line->source_event_key,
                    'line_type' => $line->line_type->value, 'amount' => $amount];
                if (isset($source['order_id'])) {
                    $orderIds[] = (int) $source['order_id'];
                }
                if ($line->line_type === SettlementLineType::CARRY_FORWARD) {
                    $prior = $this->records->statement($tenantId, (int) $line->source_id);
                    $priorOrigin = $this->records->origin($tenantId, (int) $line->source_id);
                    $priorDocument = $priorOrigin === null ? null : json_decode($priorOrigin->expected_document, true, 512, JSON_THROW_ON_ERROR);
                    if ($prior === null || $priorDocument === null || (int) $prior->id === $statementId
                        || (int) $prior->vendor_id !== (int) $origin->vendor_id
                        || (int) $prior->currency_id !== (int) $statement->currency_id
                        || SettlementMath::cmp($prior->balanceToCarry(), $amount) !== 0
                        || SettlementMath::cmp((string) $prior->net_amount, $amount) !== 0
                        || SettlementMath::cmp((string) ($priorDocument['net_amount'] ?? '0.00'), $amount) !== 0) {
                        return false;
                    }
                    $carryIds[] = (int) $line->source_id;
                }
            }
            $hash = SourceEventKeyBuilder::calculationHash($hashLines);
            if (! hash_equals($hash, $expected['calculation_hash']) || ! hash_equals($hash, (string) $statement->calculation_hash)
                || SettlementMath::cmp($sum, (string) $statement->net_amount) !== 0
                || SettlementMath::cmp($sum, $expected['net_amount']) !== 0
                || SettlementMath::cmp($gross, (string) $statement->gross_amount) !== 0
                || SettlementMath::cmp($gross, $expected['gross_amount']) !== 0
                || SettlementMath::cmp($fee, (string) $statement->commission_amount) !== 0
                || SettlementMath::cmp($fee, $expected['commission_amount']) !== 0) {
                return false;
            }
            $known = true;
            $test = false;
            $asOf = CarbonImmutable::now('UTC');
            foreach (array_chunk(array_values(array_unique($orderIds)), 200) as $page) {
                $facts = $this->orders->forOrders($tenantId, $page, $asOf);
                foreach ($page as $orderId) {
                    $fact = $facts[$orderId] ?? null;
                    $known = $known && $fact !== null && ($fact['provenance_known'] ?? false)
                        && ($fact['coverage']['owner_proven'] ?? false)
                        && (int) ($fact['vendor_id'] ?? 0) === (int) $origin->vendor_id;
                    $test = $test || (bool) ($fact['is_test'] ?? false);
                }
            }
            foreach (array_unique($carryIds) as $carryId) {
                $receipt = $this->records->receipt($tenantId, $carryId);
                $known = $known && $receipt !== null && (bool) $receipt->provenance_known
                    && (int) $receipt->vendor_id === (int) $origin->vendor_id;
                if ($receipt !== null && (CarbonImmutable::parse($receipt->recorded_at, 'UTC')->gt($verificationTime)
                    || CarbonImmutable::parse($receipt->occurred_at, 'UTC')->gt(CarbonImmutable::parse($receipt->recorded_at, 'UTC')))) {
                    return false;
                }
                $test = $test || (bool) ($receipt->is_test ?? false);
            }
            // Standalone manual amounts have no original commerce provenance.
            // They can be financially reviewed without asserting a first
            // genuine commercial statement in the merchant report.
            if (($orderIds === [] && $carryIds === []) || (! $known && ! $test)) {
                return false;
            }
            $now = $this->stamp();
            $this->records->retainReceipt(['tenant_id' => $tenantId, 'vendor_id' => (int) $origin->vendor_id,
                'statement_id' => $statementId, 'calculation_hash' => $hash, 'is_test' => (int) $test,
                'provenance_known' => (int) $known, 'occurred_at' => $now, 'recorded_at' => $now]);

            return true;
        });
    }

    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array
    {
        $this->scope($tenantId);
        if ($vendorId === null) {
            return ['reconciled_statement' => ['state' => 'not_applicable', 'occurred_at' => null, 'recorded_at' => null,
                'first_proven' => false, 'coverage_complete' => true], 'coverage' => ['complete' => true]];
        }
        abort_unless($vendorId > 0, 422);
        $rollout = $this->records->rolloutAt();
        $diagnostics = $rollout === null ? ['unknown_provenance' => 0, 'test_excluded' => 0, 'pending_verification' => 0]
            : $this->records->diagnostics($tenantId, $vendorId, $inceptionAt, $knowledgeAsOf);
        $legacy = $rollout !== null && ! $inceptionAt->gt(CarbonImmutable::parse($rollout, 'UTC'));
        $complete = $rollout !== null && ! $legacy
            && $diagnostics['unknown_provenance'] === 0 && $diagnostics['pending_verification'] === 0;
        $first = $rollout === null ? null : $this->records->firstReceipt($tenantId, $vendorId, $inceptionAt, $knowledgeAsOf);

        return ['reconciled_statement' => ['state' => $first === null ? ($complete ? 'not_observed' : 'unknown') : 'observed',
            'occurred_at' => $first === null ? null : CarbonImmutable::parse($first->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.uP'),
            'recorded_at' => $first === null ? null : CarbonImmutable::parse($first->recorded_at, 'UTC')->format('Y-m-d\TH:i:s.uP'),
            'first_proven' => $first !== null && $complete, 'coverage_complete' => $complete],
            'coverage' => ['complete' => $complete, 'source_rollout_at' => $rollout === null ? null : CarbonImmutable::parse($rollout, 'UTC')->utc()->format('Y-m-d\TH:i:s.uP'), ...$diagnostics,
                'unknown_baseline' => (int) $legacy, 'unknown_time' => 0,
                'unknown_provenance' => $diagnostics['unknown_provenance'] + $diagnostics['pending_verification'],
                'reason' => $complete ? null : ($rollout === null ? 'source_unavailable' : 'incomplete_verification')]];
    }

    public function queuePending(): int
    {
        abort_unless($this->context->id() === null, 404);
        if (! $this->records->available()) {
            return 0;
        }
        $after = 0;
        $count = 0;
        do {
            $page = $this->records->pending($after);
            foreach ($page as $row) {
                ReconcileMerchantStatement::dispatch((int) $row->tenant_id, (int) $row->statement_id);
                $after = (int) $row->id;
                $count++;
            }
        } while (count($page) === 200);

        return $count;
    }

    private function scope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
    }

    private function stamp(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }
}
