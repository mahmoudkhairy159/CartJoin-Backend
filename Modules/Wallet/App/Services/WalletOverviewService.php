<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Modules\Wallet\App\Contracts\WalletOverviewRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletOverviewServiceInterface;

final readonly class WalletOverviewService implements WalletOverviewServiceInterface
{
    public function __construct(private WalletOverviewRepositoryInterface $reports) {}

    public function platformOverview(array $filters = []): array
    {
        $tenantId = isset($filters['tenant_id']) ? (int) $filters['tenant_id'] : null;
        $currencyId = isset($filters['currency_id']) ? (int) $filters['currency_id'] : null;
        $buckets = $this->reports->currencies($tenantId, $currencyId);
        $totals = $this->reports->accountCounts($tenantId, $currencyId);
        $single = count($buckets) <= 1;
        $posted = $single ? ($buckets[0]['posted_liability'] ?? '0.00') : null;
        $held = $single ? ($buckets[0]['held_amount'] ?? '0.00') : null;

        return [
            'by_currency' => $buckets,
            'total_posted_liability' => $posted,
            'total_held' => $held,
            'total_available' => $single ? bcsub($posted, $held, 2) : null,
            ...$totals,
            'open_cases' => $this->reports->openCases($tenantId, $currencyId),
            'as_of' => now()->toIso8601String(),
        ];
    }

    /** Mixed currencies retain counts and separate currency buckets only. */
    public function insights(array $validated): array
    {
        $tenantId = isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null;
        $currencyId = isset($validated['currency_id']) ? (int) $validated['currency_id'] : null;
        $days = isset($validated['days']) ? (int) $validated['days'] : 30;
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 5;

        $currencies = $this->reports->currencies($tenantId, $currencyId);
        $mixed = count($currencies) > 1;
        $statuses = $this->reports->statuses($tenantId, $currencyId);
        $volume = $this->reports->volume($tenantId, $currencyId, $days);
        $holds = $this->reports->holds($tenantId, $currencyId);
        if ($mixed) {
            foreach ($statuses as &$row) {
                $row['posted_liability'] = $row['held_amount'] = null;
            }
            unset($row);
            foreach ($volume['buckets'] as &$row) {
                $row['credit_amount'] = $row['debit_amount'] = null;
            }
            unset($row);
            $volume['totals']['credit_amount'] = $volume['totals']['debit_amount'] = $volume['totals']['net_amount'] = null;
            foreach (['active_amount', 'expiring_24h_amount', 'overdue_amount', 'pending_adjustment_amount'] as $field) {
                $holds[$field] = null;
            }
        }

        return [
            'by_currency' => $currencies,
            'by_status' => $statuses,
            'ledger_volume' => $volume,
            'hold_pressure' => $holds,
            'top_balances' => $mixed ? [] : $this->reports->balances($tenantId, $currencyId, $limit),
            'cases' => $this->reports->cases($tenantId, $currencyId),
            'as_of' => now()->toIso8601String(),
        ];
    }
}
