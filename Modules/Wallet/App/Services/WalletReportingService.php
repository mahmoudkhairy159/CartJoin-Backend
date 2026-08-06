<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Events\WalletAccountClosed;
use Modules\Wallet\App\Events\WalletAccountFrozen;
use Modules\Wallet\App\Events\WalletAccountUnfrozen;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Repositories\WalletExportRepository;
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
                'open_cases' => (int) $this->cases->caseQueryForTenant($tenantId)->where('status', WalletReconciliationStatus::OPEN->value)->count(),
                'as_of' => now()->toIso8601String(),
            ];
        }

        return ['tenant_id' => $tenantId, 'rows' => $rows];
    }

    public function platformOverview(array $filters = []): array
    {
        $posted = DB::table('wallet_accounts')->sum('balance');
        $held = DB::table('wallet_accounts')->sum('held_balance');

        return [
            'total_posted_liability' => bcadd((string) $posted, '0', 2),
            'total_held' => bcadd((string) $held, '0', 2),
            'total_available' => bcsub((string) $posted, (string) $held, 2),
            'total_accounts' => (int) DB::table('wallet_accounts')->count(),
            'frozen_accounts' => (int) DB::table('wallet_accounts')->where('status', WalletAccountStatus::FROZEN->value)->count(),
            'closed_accounts' => (int) DB::table('wallet_accounts')->where('status', WalletAccountStatus::CLOSED->value)->count(),
            'open_cases' => (int) DB::table('wallet_reconciliation_cases')->whereIn('status', [1, 2])->count(),
            'as_of' => now()->toIso8601String(),
        ];
    }

    public function listCases(int $tenantId, array $filters = []): array
    {
        $perPage = (int) ($filters['per_page'] ?? 15);
        $query = $this->cases->caseQueryForTenant($tenantId)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', (int) $s))
            ->when($filters['case_type'] ?? null, fn ($q, $t) => $q->where('case_type', (int) $t));

        $paginator = $query->paginate($perPage);

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }

    public function showCase(int $tenantId, string $publicId): array
    {
        $case = $this->cases->findByPublicId($tenantId, $publicId);
        if ($case === null) {
            throw new WalletNotFoundException();
        }

        return ['case' => $case->toArray()];
    }

    public function resolveCase(int $tenantId, string $publicId, string $resolutionNote, ?string $actorType = null, ?int $actorId = null): array
    {
        $case = $this->cases->findByPublicId($tenantId, $publicId, lock: true);
        if ($case === null) {
            throw new WalletNotFoundException();
        }

        $case->update([
            'status' => WalletReconciliationStatus::RESOLVED->value,
            'resolution_note' => $resolutionNote,
            'resolved_at' => now(),
        ]);

        return ['case' => $case->fresh()->toArray()];
    }

    public function platformCases(array $filters = []): array
    {
        $perPage = (int) ($filters['per_page'] ?? 15);
        $query = DB::table('wallet_reconciliation_cases')->latest()
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', (int) $s));

        $paginator = $query->paginate($perPage);

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }

    public function showPlatformCase(string $publicId): array
    {
        $case = DB::table('wallet_reconciliation_cases')->where('public_id', $publicId)->first();
        if ($case === null) {
            throw new WalletNotFoundException();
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

        return ['public_id' => (string) $export->public_id, 'status' => WalletExportStatus::QUEUED->name];
    }

    public function showExport(int $tenantId, string $publicId): array
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if ($export === null) {
            throw new WalletNotFoundException();
        }

        return ['export' => $export->toArray()];
    }

    public function downloadExport(int $tenantId, string $publicId): array
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if ($export === null || $export->status !== WalletExportStatus::COMPLETED) {
            throw new WalletNotFoundException();
        }

        return ['export' => $export->toArray()];
    }

    // --- Lifecycle (freeze/unfreeze/close) used by Tenant/Admin controllers ---

    public function freeze(WalletAccountStatusCommand $command): array
    {
        return $this->transition($command, WalletAccountStatus::FROZEN, 'frozen_at', action: 'freeze');
    }

    public function unfreeze(WalletAccountStatusCommand $command): array
    {
        return $this->transition($command, WalletAccountStatus::ACTIVE, 'frozen_at', action: 'unfreeze', clear: true);
    }

    public function close(WalletAccountStatusCommand $command): array
    {
        $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
        if ($account === null) {
            throw new WalletNotFoundException();
        }

        // Closure requires zero posted/held balance, no pending adjustment, no blocking case.
        if (Money::gt((string) $account->balance, Money::zero())
            || Money::gt((string) $account->held_balance, Money::zero())) {
            throw WalletStateConflictException::forCode('wallet-close-blocked', 'wallet::app.wallet-close-blocked');
        }

        $transitioned = $this->transition($command, WalletAccountStatus::CLOSED, 'closed_at', action: 'close');

        DB::afterCommit(fn () => event(new WalletAccountClosed($command->tenantId, (string) $account->public_id, null, now(), [])));

        return $transitioned;
    }

    private function transition(WalletAccountStatusCommand $command, WalletAccountStatus $target, string $timestampColumn, string $action, bool $clear = false): array
    {
        $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
        if ($account === null) {
            throw new WalletNotFoundException();
        }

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
            outcome: \Modules\Wallet\App\Enums\WalletAuditOutcome::SUCCEEDED,
            walletAccountId: (int) $account->id,
            actorType: $command->actorType,
            actorId: $command->actorId,
            reasonCode: $command->reasonCode,
        );

        return ['account' => $account->fresh()->toArray()];
    }
}
