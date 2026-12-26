<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyOutstandingPointsDisposition;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Support\Money;

/**
 * Side-effect-free preview + policy checksum + cap calculation.
 */
final class LoyaltyEligibilityService
{
    public function __construct(
        private LoyaltyProgramRepositoryInterface $programs,
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerRepositoryInterface $ledger,
    ) {}

    public function preview(
        int $tenantId,
        int $userId,
        int $currencyId,
        int $pointsRequested,
        string $cartTotal,
    ): RedemptionPreviewResult {
        $account = $this->resolveAccount($tenantId, $userId, $currencyId);
        $version = $this->resolveActiveVersion($tenantId, $account->loyalty_program_id);
        $lots = $this->ledger->fifoAvailableLots($tenantId, (int) $account->id);
        $available = min($account->availablePoints(), (int) $lots->sum(
            fn ($lot) => max(0, $lot->remaining_points - $lot->reserved_points)
        ));

        $minimum = max($version->minimum_redemption_points, 1);
        $increment = max($version->redemption_increment, 1);

        if ($pointsRequested < $minimum) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.below_minimum'));
        }
        if ($pointsRequested % $increment !== 0) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.invalid_increment'));
        }

        $points = min($pointsRequested, $available);
        $rawValue = $this->pointsToValue($version, $points);
        $capReason = null;
        $cappedValue = $this->applyCaps($version, $rawValue, $cartTotal, $capReason);
        $applicablePoints = bccomp($cappedValue, $rawValue, 2) === 0
            ? $points
            : $this->valueToPoints($version, $cappedValue);
        $applicablePoints -= $applicablePoints % $increment;
        if ($applicablePoints < $minimum) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.insufficient_points'));
        }
        $cappedValue = $this->pointsToValue($version, $applicablePoints);
        if (bccomp($cappedValue, '0.00', 2) <= 0) {
            throw LoyaltyIneligibleException::for('insufficient_points');
        }
        $checksum = $this->checksum($version, $account);

        return new RedemptionPreviewResult(
            requestedPoints: $pointsRequested,
            applicablePoints: $applicablePoints,
            applicableValue: $cappedValue,
            capReason: $capReason,
            expiryImpact: $this->expiryImpact($tenantId, $account->id, $applicablePoints),
            policyChecksum: $checksum,
            payableRemainder: bccomp($cartTotal, $cappedValue, 2) > 0
                ? bcsub($cartTotal, $cappedValue, 2)
                : '0.00',
        );
    }

    public function resolveAccount(int $tenantId, int $userId, int $currencyId): LoyaltyAccount
    {
        $program = $this->programs->queryForTenant($tenantId)
            ->where('is_default', 1)
            ->first()
            ?? throw new LoyaltyIneligibleException(trans('loyalty::app.feature_unavailable'));
        $windDownRedemptionAllowed = $program->status === LoyaltyProgramStatus::WINDING_DOWN
            && (int) ($program->metadata['outstanding_points_disposition'] ?? 0)
                === LoyaltyOutstandingPointsDisposition::REDEEM_DURING_WIND_DOWN->value
            && $program->wind_down_ends_at?->isFuture() === true;
        if ($program->status !== LoyaltyProgramStatus::ACTIVE && ! $windDownRedemptionAllowed) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.program_not_active'));
        }
        $account = $this->accounts->findForUserProgram($tenantId, $userId, $program->id)
            ?? throw new LoyaltyIneligibleException(trans('loyalty::app.account_not_found'));
        if ($account->status !== LoyaltyAccountStatus::ACTIVE) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.account_suspended'));
        }
        if ($account->points_balance < 0) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.insufficient_points'));
        }
        if ($program->currency_id !== null && $program->currency_id !== $currencyId) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.wrong_currency'));
        }

        return $account;
    }

    public function resolveActiveVersion(int $tenantId, int $programId): LoyaltyProgramVersion
    {
        /** @var LoyaltyProgramVersion|null $v */
        $v = $this->programs->versionQueryForTenant($tenantId)
            ->where('loyalty_program_id', $programId)
            ->where('status', LoyaltyProgramVersionStatus::ACTIVE->value)
            ->latest('version_number')
            ->first();
        if ($v === null) {
            throw new LoyaltyIneligibleException(trans('loyalty::app.program_not_active'));
        }

        return $v;
    }

    public function pointsToValue(LoyaltyProgramVersion $version, int $points): string
    {
        $scaled = bcmul((string) $points, (string) $version->value_numerator, 8);

        return bcdiv($scaled, (string) max($version->value_denominator, 1), 2);
    }

    public function valueToPoints(LoyaltyProgramVersion $version, string $value): int
    {
        $scaled = bcmul($value, (string) $version->value_denominator, 8);

        return (int) bcdiv($scaled, (string) max($version->value_numerator, 1), 0);
    }

    public function applyCaps(LoyaltyProgramVersion $version, string $value, string $cartTotal, ?string &$reason): string
    {
        $reason = null;
        $capped = $value;
        $percentageCap = bcmul($cartTotal, bcdiv((string) $version->percentage_cap, '100', 8), 2);
        if (bccomp($capped, $percentageCap, 2) > 0) {
            $capped = $percentageCap;
            $reason = 'percentage_cap';
        }
        if ($version->amount_cap_minor !== null) {
            $amountCap = Money::fromMinor((int) $version->amount_cap_minor);
            if (bccomp($capped, $amountCap, 2) > 0) {
                $capped = $amountCap;
                $reason = 'amount_cap';
            }
        }

        return $capped;
    }

    public function checksum(LoyaltyProgramVersion $version, LoyaltyAccount $account): string
    {
        return hash('sha256', implode('|', [
            $version->id, $version->version_number, $version->checksum ?? '',
            $account->id, $account->lock_version,
        ]));
    }

    /** @return array<int, array{expires_at:?string,points:int}> */
    private function expiryImpact(int $tenantId, int $accountId, int $points): array
    {
        $remaining = $points;
        $impact = [];
        foreach ($this->ledger->fifoAvailableLots($tenantId, $accountId) as $lot) {
            if ($remaining <= 0) {
                break;
            }
            $available = max(0, (int) $lot->remaining_points - (int) $lot->reserved_points);
            $take = min($remaining, $available);
            if ($take === 0) {
                continue;
            }
            $impact[] = [
                'expires_at' => $lot->expires_at?->toIso8601String(),
                'points' => $take,
            ];
            $remaining -= $take;
        }

        return $impact;
    }
}
