<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\SettlementPayout\App\Models\PayoutSandboxAttempt;

final class AdyenSandboxTransfers
{
    public const URL = 'https://balanceplatform-api-test.adyen.com/btl/v4';

    public function submit(PayoutSandboxAttempt $attempt): void
    {
        $this->request()->withHeaders(['Idempotency-Key' => $attempt->reference])->post('/transfers', [
            'amount' => ['currency' => 'EUR', 'value' => $attempt->amount_minor],
            'balanceAccountId' => $attempt->source_account,
            'category' => 'bank',
            'counterparty' => ['transferInstrumentId' => $attempt->transfer_instrument],
            'priority' => 'regular',
            'reference' => $attempt->reference,
            'description' => 'CartJoin sandbox payout',
        ])->throw();
    }

    public function lookup(PayoutSandboxAttempt $attempt): ?array
    {
        if ($attempt->provider_id !== null) {
            $result = $this->request()->get('/transfers/'.rawurlencode($attempt->provider_id))->throw()->json();

            return is_array($result) ? $result : null;
        }
        $from = $attempt->first_send_at->subMinute();
        $to = now('UTC');
        if ($from->lt($to->copy()->subMonthsNoOverflow(6))) {
            return null;
        }
        $result = $this->request()->get('/transfers', [
            'balanceAccountId' => $attempt->source_account,
            'category' => 'bank', 'reference' => $attempt->reference, 'limit' => 2,
            'createdSince' => $from->toIso8601String(), 'createdUntil' => $to->toIso8601String(),
        ])->throw()->json();
        $matches = $result['data'] ?? [];
        if (count($matches) !== 1 || isset($result['_links']['next'])) {
            return null;
        }

        return is_array($matches[0]) ? $matches[0] : null;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(self::URL)->acceptJson()->withHeaders(['X-API-Key' => config('settlementpayout.adyen_sandbox.api_key')])
            ->withOptions(['allow_redirects' => false])->connectTimeout(3)->timeout(10);
    }
}
