<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Tests\TestCase;

final class PaymobRefundEvidenceTest extends TestCase
{
    public function test_only_definitive_acknowledgements_can_settle_or_release_a_refund(): void
    {
        Http::preventStrayRequests();
        $sequence = Http::fakeSequence();
        $gateway = new PaymentGateway(['config' => ['api_key' => 'fixture']]);
        $driver = new PaymobGateway;

        $cases = [
            ['broken JSON', 'unknown', null],
            [[], 'unknown', null],
            [['success' => null], 'unknown', null],
            [['success' => 'false'], 'unknown', null],
            [['success' => 0], 'unknown', null],
            [['success' => false, 'pending' => true], 'unknown', null],
            [['success' => false, 'pending' => 'invalid'], 'unknown', null],
            [['success' => false, 'amount_cents' => 449], 'unknown', null],
            [['success' => true, 'id' => 51, 'amount_cents' => 'invalid'], 'unknown', null],
            [['success' => true, 'id' => 51, 'pending' => true], 'pending', '51'],
            [['success' => false, 'id' => 51, 'pending' => true], 'pending', '51'],
            [['success' => true, 'id' => []], 'unknown', null],
            [['success' => true], 'unknown', null],
            [['success' => false, 'pending' => false], 'failed', null],
            [['success' => true, 'id' => 51], 'refunded', '51'],
        ];
        foreach ($cases as $index => [$payload, $status, $reference]) {
            $sequence->push(['token' => 'fixture'])->push($payload);
            $result = $driver->refund($gateway, '15', 450, 'request-'.$index);
            self::assertSame($status, $result->status, 'Response '.$index);
            self::assertSame($reference, $result->providerRefundReference);
            self::assertSame($status === 'refunded', $result->successful);
        }
        Http::assertSentCount(2 * count($cases));
    }

    public function test_only_the_requested_child_with_the_correct_amount_can_resolve_a_refund(): void
    {
        Http::preventStrayRequests();
        $sequence = Http::fakeSequence();
        $gateway = new PaymentGateway(['config' => ['api_key' => 'fixture']]);
        $driver = new PaymobGateway;
        $refund = ['id' => 51, 'is_refund' => true, 'amount_cents' => 450, 'success' => false, 'pending' => false];

        foreach ([
            ['id' => 52], ['amount_cents' => 'unknown'], ['amount_cents' => null],
            ['amount_cents' => 451], ['pending' => true], ['is_refund' => false],
        ] as $override) {
            $sequence->push(['token' => 'fixture'])->push($override + $refund);
            self::assertNull($driver->lookupRefund($gateway, '15', '51', 450));
        }
        $sequence->push(['token' => 'fixture'])->push($refund);
        self::assertSame(['status' => 'not_executed'], $driver->lookupRefund($gateway, '15', '51', 450));
        $sequence->push(['token' => 'fixture'])->push(['success' => true] + $refund);
        self::assertSame(['status' => 'executed', 'provider_refund_id' => '51'], $driver->lookupRefund($gateway, '15', '51', 450));
    }
}
