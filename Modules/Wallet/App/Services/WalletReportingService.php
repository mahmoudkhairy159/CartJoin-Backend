<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Events\WalletAccountClosed;
use Modules\Wallet\App\Events\WalletAccountFrozen;
use Modules\Wallet\App\Events\WalletAccountUnfrozen;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Jobs\GenerateWalletExportJob;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletAdjustmentRequestRepository;
use Modules\Wallet\App\Repositories\WalletExportRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Support\Money;

/**
 * Reporting, lifecycle, reconciliation-case, and export service (T124 / T112).
 */
final class WalletReportingService implements WalletReportingServiceInterface
{
    public function __construct(
        private readonly WalletAccountRepository $accounts,
        private readonly WalletReconciliationCaseRepository $cases,
        private readonly WalletExportRepository $exports,
        private readonly WalletReconciliationService $reconciliation,
        private readonly WalletAuditService $audit,
        private readonly WalletAdjustmentRequestRepository $adjustments,
    ) {}

    public function liability(int $tenantId): array
    {
        $currencies = DB::table('wallet_accounts')
            ->where('tenant_id', $tenantId)
            ->join('currencies', 'currencies.id', '=', 'wallet_accounts.currency_id')
            ->select('currencies.id', 'currencies.code')
            ->distinct()
            ->get();

        $rows = [];
        foreach ($currencies as $currency) {
            $posted = $this->accounts->sumPostedBalanceForTenant($tenantId, (int) $currency->id);
            $held = $this->accounts->sumHeldBalanceForTenant($tenantId, (int) $currency->id);
            $rows[] = [
                'currency_id' => (int) $currency->id,
                'currency_code' => $currency->code,
                'posted_liability' => $posted,
                'held_amount' => $held,
                'available_liability' => bcsub($posted, $held, 2),
                'active_accounts' => (int) DB::table('wallet_accounts')->where('tenant_id', $tenantId)->where('currency_id', $currency->id)->count(),
                'open_cases' => (int) DB::table('wallet_reconciliation_cases as cases')
                    ->join('wallet_accounts as accounts', 'accounts.id', '=', 'cases.wallet_account_id')
                    ->where('cases.tenant_id', $tenantId)
                    ->where('accounts.currency_id', (int) $currency->id)
                    ->whereIn('cases.status', [WalletReconciliationStatus::OPEN->value, WalletReconciliationStatus::INVESTIGATING->value])
                    ->count(),
                'as_of' => now()->toIso8601String(),
            ];
        }

        return ['tenant_id' => $tenantId, 'rows' => $rows];
    }

    public function platformOverview(array $filters = []): array
    {
        // Intentionally platform-wide: this method backs the platform finance
        // surface and may optionally narrow to one tenant.
        $scope = DB::table('wallet_accounts')
            ->when($filters['tenant_id'] ?? null, fn ($query, $tenantId) => $query->where('tenant_id', (int) $tenantId))
            ->when($filters['currency_id'] ?? null, fn ($query, $currencyId) => $query->where('currency_id', (int) $currencyId));
        $posted = (clone $scope)->sum('balance');
        $held = (clone $scope)->sum('held_balance');

        return [
            'total_posted_liability' => bcadd((string) $posted, '0', 2),
            'total_held' => bcadd((string) $held, '0', 2),
            'total_available' => bcsub((string) $posted, (string) $held, 2),
            'total_accounts' => (int) (clone $scope)->count(),
            'frozen_accounts' => (int) (clone $scope)->where('status', WalletAccountStatus::FROZEN->value)->count(),
            'closed_accounts' => (int) (clone $scope)->where('status', WalletAccountStatus::CLOSED->value)->count(),
            'open_cases' => (int) DB::table('wallet_reconciliation_cases as cases')
                ->join('wallet_accounts as accounts', 'accounts.id', '=', 'cases.wallet_account_id')
                ->when($filters['tenant_id'] ?? null, fn ($query, $tenantId) => $query->where('cases.tenant_id', (int) $tenantId))
                ->when($filters['currency_id'] ?? null, fn ($query, $currencyId) => $query->where('accounts.currency_id', (int) $currencyId))
                ->whereIn('cases.status', [WalletReconciliationStatus::OPEN->value, WalletReconciliationStatus::INVESTIGATING->value])
                ->count(),
            'as_of' => now()->toIso8601String(),
        ];
    }

    public function listCases(int $tenantId, array $filters = []): array
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $paginator = $this->cases->caseQueryForTenant($tenantId)
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'severity' => $filters['severity'] ?? null,
                'caseType' => $filters['case_type'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->paginate($perPage);

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }

    public function showCase(int $tenantId, string $publicId): array
    {
        $case = $this->cases->findByPublicId($tenantId, $publicId);
        if ($case === null) {
            throw new WalletNotFoundException;
        }

        return ['case' => $case->toArray()];
    }

    public function resolveCase(int $tenantId, string $publicId, string $resolutionNote, ?string $actorType = null, ?int $actorId = null): array
    {
        return DB::transaction(function () use ($tenantId, $publicId, $resolutionNote, $actorType, $actorId): array {
            $case = $this->cases->findByPublicId($tenantId, $publicId, lock: true);
            if ($case === null) {
                throw new WalletNotFoundException;
            }

            // Only a live case can be resolved. Re-resolving a terminal case would
            // overwrite the original resolution evidence with a new note.
            if (! in_array($case->status, [WalletReconciliationStatus::OPEN, WalletReconciliationStatus::INVESTIGATING], true)) {
                throw WalletStateConflictException::forCode('wallet-case-terminal', 'wallet::app.wallet-case-terminal');
            }

            $case->update([
                'status' => WalletReconciliationStatus::RESOLVED->value,
                'resolution_note' => $resolutionNote,
                'assigned_to_type' => $actorType,
                'assigned_to_id' => $actorId,
                'resolved_at' => now(),
            ]);

            // REQ-061-021: reconciliation resolution is a privileged action and
            // must leave durable, attributable audit evidence.
            $this->audit->record(
                tenantId: $tenantId,
                action: 'wallet.reconciliation.resolve',
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: $case->wallet_account_id !== null ? (int) $case->wallet_account_id : null,
                actorType: $actorType,
                actorId: $actorId,
                targetPublicId: (string) $case->public_id,
            );

            return ['case' => $case->fresh()->toArray()];
        }, 3);
    }

    public function platformCases(array $filters = []): array
    {
        // Platform-wide by default: access is restricted by the platform
        // reconciliation permission at the controller boundary. An optional
        // `tenant_id` filter narrows the listing to one tenant.
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $paginator = WalletReconciliationCase::query()
            ->latest()
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'severity' => $filters['severity'] ?? null,
                'caseType' => $filters['case_type'] ?? null,
                'tenantId' => $filters['tenant_id'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->paginate($perPage);

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }

    public function showPlatformCase(string $publicId): array
    {
        // Intentionally platform-wide for the permission-gated platform case
        // detail surface; public_id is globally unique.
        $case = DB::table('wallet_reconciliation_cases')->where('public_id', $publicId)->first();
        if ($case === null) {
            throw new WalletNotFoundException;
        }

        return ['case' => (array) $case];
    }

    public function requestExport(int $tenantId, string $exportType, array $filters, ?string $actorType = null, ?int $actorId = null): array
    {
        $export = WalletExport::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'requester_type' => $actorType,
            'requester_id' => $actorId,
            'export_type' => $exportType,
            'filter_snapshot' => $filters,
            'status' => WalletExportStatus::QUEUED->value,
            'requested_at' => now(),
            'expires_at' => now()->addDays((int) config('wallet.export_retention_days', 7)),
        ]);

        GenerateWalletExportJob::dispatch($tenantId, (string) $export->public_id)->afterCommit();

        return ['public_id' => (string) $export->public_id, 'status' => WalletExportStatus::QUEUED->name];
    }

    public function showExport(int $tenantId, string $publicId): array
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if ($export === null) {
            throw new WalletNotFoundException;
        }

        return ['export' => $export->toArray()];
    }

    public function downloadExport(int $tenantId, string $publicId): array
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if ($export === null || $export->status !== WalletExportStatus::COMPLETED) {
            throw new WalletNotFoundException;
        }

        return ['export' => $export->toArray()];
    }

    // --- Lifecycle (freeze/unfreeze/close) used by Tenant/Admin controllers ---

    public function freeze(WalletAccountStatusCommand $command): array
    {
        return $this->transition($command, [WalletAccountStatus::ACTIVE], WalletAccountStatus::FROZEN, 'frozen_at', action: 'freeze');
    }

    public function unfreeze(WalletAccountStatusCommand $command): array
    {
        return $this->transition($command, [WalletAccountStatus::FROZEN], WalletAccountStatus::ACTIVE, 'frozen_at', action: 'unfreeze', clear: true);
    }

    public function beginClosing(WalletAccountStatusCommand $command): array
    {
        return $this->transition(
            $command,
            [WalletAccountStatus::ACTIVE, WalletAccountStatus::FROZEN],
            WalletAccountStatus::CLOSING,
            'closing_at',
            action: 'begin-closing',
        );
    }

    public function close(WalletAccountStatusCommand $command): array
    {
        return DB::transaction(function () use ($command): array {
            $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            $hasBlockingCase = $this->cases->caseQueryForTenant($command->tenantId)
                ->where('wallet_account_id', $account->id)
                ->whereIn('status', [WalletReconciliationStatus::OPEN->value, WalletReconciliationStatus::INVESTIGATING->value])
                ->exists();
            if ($account->status !== WalletAccountStatus::CLOSING
                || ! Money::eq((string) $account->balance, Money::zero())
                || ! Money::eq((string) $account->held_balance, Money::zero())
                || $this->adjustments->countPendingForAccount($command->tenantId, (int) $account->id) > 0
                || $hasBlockingCase) {
                throw WalletStateConflictException::forCode('wallet-close-blocked', 'wallet::app.wallet-close-blocked');
            }

            $this->applyTransition($account, $command, WalletAccountStatus::CLOSED, 'closed_at', 'close');
            DB::afterCommit(fn () => event(new WalletAccountClosed($command->tenantId, (string) $account->public_id, null, now(), [])));

            return ['account' => $this->lifecycleAccount($account->fresh())];
        }, 3);
    }

    private function transition(WalletAccountStatusCommand $command, array $allowedFrom, WalletAccountStatus $target, string $timestampColumn, string $action, bool $clear = false): array
    {
        return DB::transaction(function () use ($command, $allowedFrom, $target, $timestampColumn, $action, $clear): array {
            $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            if (! in_array($account->status, $allowedFrom, true)) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-state-conflict');
            }

            $this->applyTransition($account, $command, $target, $timestampColumn, $action, $clear);

            if ($target === WalletAccountStatus::FROZEN) {
                DB::afterCommit(fn () => event(new WalletAccountFrozen($command->tenantId, (string) $account->public_id, null, now(), [])));
            } elseif ($target === WalletAccountStatus::ACTIVE) {
                DB::afterCommit(fn () => event(new WalletAccountUnfrozen($command->tenantId, (string) $account->public_id, null, now(), [])));
            }

            return ['account' => $this->lifecycleAccount($account->fresh())];
        }, 3);
    }

    private function applyTransition(WalletAccount $account, WalletAccountStatusCommand $command, WalletAccountStatus $target, string $timestampColumn, string $action, bool $clear = false): void
    {
        $update = [
            'status' => $target->value,
            'status_reason_code' => $command->reasonCode,
            'status_note' => $command->note,
            'status_changed_by_type' => $command->actorType,
            'status_changed_by_id' => $command->actorId,
            $timestampColumn => now(),
        ];
        if ($clear) {
            $update[$timestampColumn] = null;
        }

        $account->update($update);

        $this->audit->record(
            tenantId: $command->tenantId,
            action: "wallet.account.{$action}",
            outcome: WalletAuditOutcome::SUCCEEDED,
            walletAccountId: (int) $account->id,
            actorType: $command->actorType,
            actorId: $command->actorId,
            reasonCode: $command->reasonCode,
        );
    }

    private function lifecycleAccount(WalletAccount $account): array
    {
        return [
            'public_id' => (string) $account->public_id,
            'status' => [
                'value' => $account->status->value,
                'name' => $account->status->name,
                'label' => $account->status->label(),
            ],
            'frozen_at' => $account->frozen_at?->toIso8601String(),
            'closing_at' => $account->closing_at?->toIso8601String(),
            'closed_at' => $account->closed_at?->toIso8601String(),
        ];
    }
}
