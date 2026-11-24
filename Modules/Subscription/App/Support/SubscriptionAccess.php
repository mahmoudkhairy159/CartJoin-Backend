<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

use Carbon\CarbonInterface;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\TenantSubscription;

final class SubscriptionAccess
{
    public static function isUnconvertedTrial(TenantSubscription $subscription): bool
    {
        return $subscription->status === SubscriptionStatus::TRIALING
            || ($subscription->paid_grace_ends_at === null && $subscription->trial_ends_at?->equalTo($subscription->period_ends_at));
    }

    public static function trialDeadline(TenantSubscription $subscription): CarbonInterface
    {
        return $subscription->trial_ends_at ?? $subscription->period_ends_at;
    }

    /** @return array{state: string, access_ends_at: ?string, grace_ends_at: ?string, new_sales_allowed: bool} */
    public static function describe(?TenantSubscription $subscription, bool $tenantActive, CarbonInterface $asOf): array
    {
        if (! $tenantActive || $subscription === null) {
            return self::result($tenantActive ? 'legacy' : 'tenant_inactive', $tenantActive);
        }

        $ends = $subscription->period_ends_at;
        $cancelAtEnd = $subscription->cancel_at_period_end && $asOf->gte($ends);
        if ($subscription->status === SubscriptionStatus::CANCELLED || $cancelAtEnd) {
            return self::result('cancelled', false, $ends);
        }

        if (self::isUnconvertedTrial($subscription)) {
            $deadline = self::trialDeadline($subscription);
            if ($deadline->lte($subscription->period_starts_at)) {
                return self::result('activation_required', false, $deadline);
            }
            $open = $subscription->status === SubscriptionStatus::TRIALING && $asOf->lt($deadline);

            return self::result($open ? 'trialing' : 'trial_expired', $open, $deadline);
        }

        if ($subscription->status === SubscriptionStatus::EXPIRED) {
            return self::result('activation_required', false, $ends);
        }

        if ($subscription->prepaid_invoice_id !== null && $asOf->gte($ends)) {
            return self::result('renewal_funded', false, $ends);
        }

        $grace = $subscription->cancel_at_period_end ? null : $subscription->paid_grace_ends_at;
        if ($subscription->status === SubscriptionStatus::ACTIVE && $asOf->lt($ends)) {
            return self::result('active', true, $grace ?? $ends, $grace);
        }
        if (in_array($subscription->status, [SubscriptionStatus::ACTIVE, SubscriptionStatus::PAST_DUE], true) && $grace !== null && $asOf->lt($grace)) {
            return self::result('grace', true, $grace, $grace);
        }

        return self::result('sales_restricted', false, $grace ?? $ends, $grace);
    }

    private static function result(string $state, bool $allowed, ?CarbonInterface $ends = null, ?CarbonInterface $grace = null): array
    {
        return ['state' => $state, 'access_ends_at' => $ends?->toIso8601String(), 'grace_ends_at' => $grace?->toIso8601String(), 'new_sales_allowed' => $allowed];
    }
}
