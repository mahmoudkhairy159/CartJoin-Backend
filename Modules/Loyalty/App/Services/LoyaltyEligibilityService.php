<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\DTOs\RedemptionPreviewResult;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;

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
        $available = $account->availablePoints();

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
        $checksum = $this->checksum($version, $account);

        return new RedemptionPreviewResult(
            requestedPoints: $pointsRequested,
            applicablePoints: $applicablePoints,
            applicableValue: $cappedValue,
            capReason: $capReason,
            expiryImpact: null,
            policyChecksum: $checksum,
            payableRemainder: bcsub($cartTotal, $cappedValue, 2),
        );
    }

    public function resolveAccount(int $tenantId, int $userId, int $currencyId): LoyaltyAccount
    {
        $program = $this->programs->findActiveForTenant($tenantId)
            ?? $this->programs->findDefaultForTenant($tenantId)
            ?? throw new LoyaltyIneligibleException(trans('loyalty::app.feature_unavailable'));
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
            ->where('status', 4)
            ->latest('version_number')
            ->first()
            ?? $this->programs->versionQueryForTenant($tenantId)
                ->where('loyalty_program_id', $programId)
                ->latest('version_number')
                ->firstOrFail();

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

    private function applyCaps(LoyaltyProgramVersion $version, string $value, string $cartTotal, ?string &$reason): string
    {
        $reason = null;
        $capped = $value;
        $percentageCap = bcmul($cartTotal, bcdiv((string) $version->percentage_cap, '100', 8), 2);
        if (bccomp($capped, $percentageCap, 2) > 0) {
            $capped = $percentageCap;
            $reason = 'percentage_cap';
        }
        if ($version->amount_cap_minor !== null && bccomp($capped, (string) $version->amount_cap_minor, 2) > 0) {
            $capped = (string) $version->amount_cap_minor;
            $reason = 'amount_cap';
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
}
