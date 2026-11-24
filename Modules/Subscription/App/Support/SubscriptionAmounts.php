<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

final class SubscriptionAmounts
{
    public static function policy(): ?array
    {
        $mode = config('subscription.tax.mode');
        $rate = (string) config('subscription.tax.rate');
        $version = (string) config('subscription.tax.version');
        if ($version === '' || ! in_array($mode, ['zero', 'inclusive', 'exclusive'], true)
            || preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $rate) !== 1
            || bccomp($rate, '100', 4) > 0 || ($mode === 'zero' && bccomp($rate, '0', 4) !== 0)) {
            return null;
        }

        return ['version' => $version, 'mode' => $mode, 'rate' => $rate];
    }

    public static function calculate(string $price, bool $isTest): array
    {
        if (bccomp($price, '99999999.99', 2) > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['total' => __('subscription::billing.invoice_total_unsupported')]);
        }
        $policy = $isTest ? null : self::policy();
        $amounts = ['subtotal' => $price, 'discount_total' => '0.00', 'tax_total' => '0.00',
            'total' => $price, 'tax_policy' => $policy];
        if ($policy === null || $policy['mode'] === 'zero') {
            return $amounts;
        }

        $divisor = $policy['mode'] === 'inclusive' ? bcadd('100', $policy['rate'], 4) : '100';
        $tax = bcadd(bcdiv(bcmul($price, $policy['rate'], 8), $divisor, 8), '0.005', 2);
        $amounts['tax_total'] = $tax;
        if ($policy['mode'] === 'inclusive') {
            $amounts['subtotal'] = bcsub($price, $tax, 2);
        } else {
            $amounts['total'] = bcadd($price, $tax, 2);
        }

        if (bccomp($amounts['total'], '99999999.99', 2) > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['total' => __('subscription::billing.invoice_total_unsupported')]);
        }

        return $amounts;
    }
}
