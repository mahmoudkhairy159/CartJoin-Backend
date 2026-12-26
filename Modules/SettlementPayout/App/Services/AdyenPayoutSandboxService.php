<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;
use Modules\SettlementPayout\App\Contracts\PayoutSandboxRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutSandboxStatus as Status;
use Modules\SettlementPayout\App\Jobs\ProcessAdyenSandboxPayout;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\PayoutSandboxAttempt;
use Modules\SettlementPayout\App\Support\AdyenSandboxTransfers;

final readonly class AdyenPayoutSandboxService implements AdyenPayoutSandboxServiceInterface
{
    public function __construct(
        private PayoutSandboxRepositoryInterface $attempts,
        private SettlementPayoutServiceInterface $payouts,
        private SettlementRepositoryInterface $settlements,
        private TenantContextInterface $context,
        private AdyenSandboxTransfers $transfers,
    ) {}

    public function request(int $tenantId, int $payoutId): PayoutSandboxAttempt
    {
        $configuration = $this->configuration($tenantId);

        return DB::transaction(function () use ($tenantId, $payoutId, $configuration): PayoutSandboxAttempt {
            $this->settlements->lockTenant($tenantId);
            $attempt = $this->attempts->forPayout($tenantId, $payoutId);
            if ($attempt === null) {
                $payout = $this->payouts->eligibleSandboxPayout($tenantId, $payoutId);
                $this->checkPayoutBinding($payout, $configuration);
                $attempt = $this->attempts->createAttempt([
                    'tenant_id' => $tenantId, 'payout_id' => $payoutId, 'reference' => (string) Str::uuid(),
                    'source_account' => $configuration['source_account'], 'transfer_instrument' => $configuration['transfer_instrument'],
                    'verification_version' => $payout->destination_verification_version,
                    'amount_minor' => (int) bcmul($payout->amount, '100', 0), 'status' => Status::QUEUED,
                ]);
            }
            $this->dispatch($attempt, allowSend: $attempt->first_send_at === null);

            return $attempt;
        }, 3);
    }

    public function check(int $tenantId, int $payoutId): PayoutSandboxAttempt
    {
        $this->configuration($tenantId);
        $attempt = $this->attempts->forPayout($tenantId, $payoutId);
        abort_if($attempt === null, 404);
        $this->dispatch($attempt, allowSend: false);

        return $attempt;
    }

    public function run(int $tenantId, int $attemptId, bool $allowSend): void
    {
        $configuration = $this->configuration($tenantId);
        [$attempt, $send] = DB::transaction(function () use ($tenantId, $attemptId, $configuration, $allowSend): array {
            $this->settlements->lockTenant($tenantId);
            $attempt = $this->attempts->forId($tenantId, $attemptId);
            abort_unless($attempt->source_account === $configuration['source_account']
                && $attempt->transfer_instrument === $configuration['transfer_instrument'], 409);
            if (! $allowSend || $attempt->first_send_at !== null) {
                return [$attempt, false];
            }
            $payout = $this->payouts->eligibleSandboxPayout($tenantId, (int) $attempt->payout_id);
            $this->checkPayoutBinding($payout, $configuration);
            abort_unless($attempt->verification_version === $payout->destination_verification_version
                && $attempt->amount_minor === (int) bcmul($payout->amount, '100', 0), 409);
            $attempt->status = Status::UNKNOWN;
            $attempt->first_send_at = now();
            $this->attempts->persist($attempt);

            return [$attempt, true];
        }, 3);

        if ($send) {
            try {
                $this->transfers->submit($attempt);
            } catch (RequestException|ConnectionException) {
                // The provider may have executed. Proceed to lookup only.
            }
        }
        if ($attempt->first_send_at !== null) {
            $this->applyObservation($tenantId, $attemptId, $this->transfers->lookup($attempt));
        }
    }

    public function receive(string $body, string $protocol, string $signature): void
    {
        $tenantId = (int) config('settlementpayout.adyen_sandbox.tenant_id');
        $configuration = $this->configuration($tenantId);
        $key = $configuration['hmac_key'] ?? null;
        abort_unless(is_string($key) && strlen($key) === 64 && ctype_xdigit($key)
            && strlen($body) <= 1048576 && $protocol === 'HmacSHA256'
            && hash_equals(base64_encode(hash_hmac('sha256', $body, hex2bin($key), true)), $signature), 401);
        $event = json_decode($body, true);
        abort_unless(is_array($event) && ($event['environment'] ?? null) === 'test', 422);
        if (! in_array($event['type'] ?? null, ['balancePlatform.transfer.created', 'balancePlatform.transfer.updated'], true)) {
            return;
        }
        $reference = $event['data']['reference'] ?? null;
        $sequence = $event['data']['sequenceNumber'] ?? null;
        if (! is_string($reference) || ! Str::isUuid($reference) || ! is_int($sequence) || $sequence < 1) {
            return;
        }
        DB::transaction(function () use ($tenantId, $reference, $sequence, $body): void {
            $this->settlements->lockTenant($tenantId);
            $attempt = $this->attempts->forReference($tenantId, $reference);
            if ($attempt !== null && $attempt->first_send_at !== null
                && $this->attempts->retainNotification($attempt, $sequence, hash('sha256', $body))) {
                $this->dispatch($attempt, allowSend: false);
            }
        }, 3);
    }

    private function applyObservation(int $tenantId, int $attemptId, ?array $data): void
    {
        DB::transaction(function () use ($tenantId, $attemptId, $data): void {
            $this->settlements->lockTenant($tenantId);
            $attempt = $this->attempts->forId($tenantId, $attemptId);
            $attempt->last_checked_at = now();
            $id = $data['id'] ?? null;
            if ($data === null || ! is_string($id) || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) !== 1
                || ($attempt->provider_id !== null && $attempt->provider_id !== $id)
                || ($data['reference'] ?? null) !== $attempt->reference
                || ($data['balanceAccount']['id'] ?? $data['balanceAccountId'] ?? null) !== $attempt->source_account
                || ($data['counterparty']['transferInstrumentId'] ?? null) !== $attempt->transfer_instrument
                || ($data['amount']['currency'] ?? null) !== 'EUR' || ($data['amount']['value'] ?? null) !== $attempt->amount_minor
                || ($data['category'] ?? null) !== 'bank' || ($data['direction'] ?? null) !== 'outgoing') {
                $this->attempts->persist($attempt);

                return;
            }

            $sequence = $data['sequenceNumber'] ?? 0;
            if (! is_int($sequence) || $sequence < 0) {
                return;
            }
            $observed = match (true) {
                ($data['status'] ?? null) === 'returned' => Status::RETURNED,
                in_array($data['status'] ?? null, ['refused', 'failed'], true) => Status::REFUSED,
                ($data['tracking']['status'] ?? null) === 'credited' => Status::CREDITED,
                default => Status::PENDING,
            };
            $attempt->provider_id = $id;
            if ($sequence >= $attempt->provider_sequence && $attempt->status !== Status::RETURNED
                && (! in_array($attempt->status, [Status::CREDITED, Status::REFUSED], true) || $observed === Status::RETURNED)) {
                $attempt->provider_sequence = $sequence;
                $attempt->status = $observed;
            }
            $this->attempts->persist($attempt);
        }, 3);
    }

    private function configuration(int $tenantId): array
    {
        $config = config('settlementpayout.adyen_sandbox');
        abort_unless(app()->environment(['local', 'testing']) && $config['enabled'] && $tenantId > 0
            && $tenantId === (int) $config['tenant_id'] && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        abort_unless((int) $config['payout_account_id'] > 0 && Str::isUuid($config['verification_version'] ?? '')
            && ! empty($config['source_account']) && ! empty($config['transfer_instrument']) && ! empty($config['api_key']), 409);

        return $config;
    }

    private function checkPayoutBinding(Payout $payout, array $configuration): void
    {
        abort_unless((int) $payout->vendor_payout_account_id === (int) $configuration['payout_account_id']
            && $payout->destination_verification_version === $configuration['verification_version']
            && $payout->currency?->code === 'EUR' && bccomp($payout->amount, '0.00', 2) > 0, 409);
    }

    private function dispatch(PayoutSandboxAttempt $attempt, bool $allowSend): void
    {
        $tenantId = (int) $attempt->tenant_id;
        $attemptId = (int) $attempt->id;
        DB::afterCommit(static function () use ($tenantId, $attemptId, $allowSend): void {
            try {
                ProcessAdyenSandboxPayout::dispatch($tenantId, $attemptId, $allowSend);
            } catch (\Throwable $error) {
                report($error);
            }
        });
    }
}
