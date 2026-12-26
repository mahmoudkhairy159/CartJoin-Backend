<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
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
use Modules\Wallet\App\Queries\WalletHistoryQuery;
use Modules\Wallet\App\Queries\WalletLiabilityByCurrencyQuery;
use Modules\Wallet\App\Queries\WalletLiabilityPeriodQuery;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletAdjustmentRequestRepository;
use Modules\Wallet\App\Repositories\WalletCashbackRepository;
use Modules\Wallet\App\Repositories\WalletExportRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Support\Money;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        private readonly WalletCaseDesk $desk,
        private readonly WalletReviewRuns $runs,
        private readonly WalletLiabilityPeriodQuery $period,
        private readonly WalletAdjustmentRequestRepository $adjustments,
    ) {}

    public function liability(int $tenantId, array $filters = []): array
    {
        return $this->period->execute($tenantId, $filters);
    }

    public function startRun(int $tenant, string $key): array
    {
        return $this->runs->start($tenant, $key);
    }

    public function listRuns(?int $tenant, int $page = 1): array
    {
        return $this->runs->listing($tenant, $page);
    }

    public function assertRunVisible(?int $tenant, string $id): void
    {
        $this->runs->requireRun($tenant, $id);
    }

    public function showRun(?int $tenant, string $id, int $page = 1): array
    {
        return $this->runs->show($tenant, $id, $page);
    }

    public function platformAccountTenant(string $account): int
    {
        $tenant = DB::table('wallet_accounts')->where('public_id', $account)->value('tenant_id');

        return $tenant === null ? throw new WalletNotFoundException : (int) $tenant;
    }

    public function platformOverview(array $filters = []): array
    {
        // Intentionally platform-wide: this method backs the platform finance
        // surface and may optionally narrow to one tenant.
        $scope = DB::table('wallet_accounts')
            ->when($filters['tenant_id'] ?? null, fn ($query, $tenantId) => $query->where('tenant_id', (int) $tenantId))
            ->when($filters['currency_id'] ?? null, fn ($query, $currencyId) => $query->where('currency_id', (int) $currencyId));
        $buckets = app(WalletLiabilityByCurrencyQuery::class)->execute(
            isset($filters['tenant_id']) ? (int) $filters['tenant_id'] : null,
            isset($filters['currency_id']) ? (int) $filters['currency_id'] : null,
        );
        $single = count($buckets) <= 1;
        $posted = $single ? ($buckets[0]['posted_liability'] ?? '0.00') : null;
        $held = $single ? ($buckets[0]['held_amount'] ?? '0.00') : null;

        return [
            'by_currency' => $buckets,
            'total_posted_liability' => $posted,
            'total_held' => $held,
            'total_available' => $single ? bcsub($posted, $held, 2) : null,
            'total_accounts' => (int) (clone $scope)->count(),
            'frozen_accounts' => (int) (clone $scope)->where('status', WalletAccountStatus::FROZEN->value)->count(),
            'closed_accounts' => (int) (clone $scope)->where('status', WalletAccountStatus::CLOSED->value)->count(),
            'open_cases' => (int) DB::table('wallet_reconciliation_cases as cases')
                ->leftJoin('wallet_accounts as accounts', fn ($join) => $join->on('accounts.id', '=', 'cases.wallet_account_id')->on('accounts.tenant_id', '=', 'cases.tenant_id'))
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
            ->addSelect(['wallet_reconciliation_cases.*', 'account_public_id' => DB::table('wallet_accounts')->select('public_id')
                ->whereColumn('wallet_accounts.id', 'wallet_reconciliation_cases.wallet_account_id')
                ->whereColumn('wallet_accounts.tenant_id', 'wallet_reconciliation_cases.tenant_id')->limit(1)])
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'severity' => $filters['severity'] ?? null,
                'caseType' => $filters['case_type'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->paginate(ApiPagination::limit($perPage), ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ApiPagination::metadata($paginator),
        ];
    }

    public function showCase(int $tenantId, string $publicId): array
    {
        return $this->desk->detail($tenantId, $publicId);
    }

    public function resolveCase(int $tenantId, string $publicId, string $resolutionNote, ?string $actorType = null,
        ?int $actorId = null, ?int $revision = null, ?string $key = null): array
    {
        // Older clients send a note alone. A redelivery must never close a subsequently reopened case.
        $key ??= (string) Uuid::uuid5($publicId, json_encode([$tenantId, $actorType, $actorId, $resolutionNote, $revision], JSON_THROW_ON_ERROR));

        return $this->caseCommand($tenantId, $publicId, 'verify', ['note' => $resolutionNote, 'request_key' => $key, 'revision' => $revision],
            (string) $actorType, (int) $actorId);
    }

    public function caseCommand(int $tenant, string $id, string $action, array $input, string $actorType, int $actorId): array
    {
        return $this->desk->command($tenant, $id, $action, $input, $actorType, $actorId);
    }

    public function platformCases(array $filters = []): array
    {
        // Platform-wide by default: access is restricted by the platform
        // reconciliation permission at the controller boundary. An optional
        // `tenant_id` filter narrows the listing to one tenant.
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));
        $paginator = WalletReconciliationCase::query()
            ->latest()
            ->addSelect(['wallet_reconciliation_cases.*', 'account_public_id' => DB::table('wallet_accounts')->select('public_id')
                ->whereColumn('wallet_accounts.id', 'wallet_reconciliation_cases.wallet_account_id')
                ->whereColumn('wallet_accounts.tenant_id', 'wallet_reconciliation_cases.tenant_id')->limit(1)])
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'severity' => $filters['severity'] ?? null,
                'caseType' => $filters['case_type'] ?? null,
                'tenantId' => $filters['tenant_id'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->paginate(ApiPagination::limit($perPage), ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ApiPagination::metadata($paginator),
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

        return $this->desk->detail((int) $case->tenant_id, $publicId);
    }

    public function requestExport(int $tenantId, string $exportType, array $filters, ?string $actorType = null, ?int $actorId = null): array
    {
        return DB::transaction(function () use ($tenantId, $exportType, $filters, $actorType, $actorId): array {
            $history = app(WalletHistoryQuery::class);
            $cutoff = $history->cutoff($filters, completedSecond: $exportType !== 'ledger');
            $bounds = $history->bounds($tenantId);
            $export = WalletExport::query()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'requester_type' => $actorType,
                'requester_id' => $actorId,
                'export_type' => $exportType,
                'filter_snapshot' => [...$filters, ...$bounds],
                'cutoff_at' => $cutoff,
                'reconciliation_run_public_id' => DB::table('wallet_reconciliation_runs')->where('tenant_id', $tenantId)
                    ->where('status', 3)->where('id', '<=', $bounds['run_through_id'])->where('completed_at', '<=', $cutoff)->latest('completed_at')->orderByDesc('id')->value('public_id'),
                'status' => WalletExportStatus::QUEUED->value,
                'requested_at' => now(),
                'expires_at' => now()->addDays((int) config('wallet.export_retention_days', 7)),
            ]);

            GenerateWalletExportJob::dispatch($tenantId, (string) $export->public_id)->afterCommit();

            return ['public_id' => (string) $export->public_id, 'status' => WalletExportStatus::QUEUED->name];
        }, 3);
    }

    public function showExport(int $tenantId, string $publicId): array
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if ($export === null) {
            throw new WalletNotFoundException;
        }

        return ['export' => $export->toArray()];
    }

    public function downloadExport(int $tenantId, string $publicId): StreamedResponse
    {
        $export = $this->exports->findByPublicId($tenantId, $publicId);
        if (! $export || $export->status !== WalletExportStatus::COMPLETED || $export->expires_at?->isPast()
            || ! str_starts_with((string) $export->file_path, "wallet-exports/{$tenantId}/")) {
            throw new WalletNotFoundException;
        }
        $disk = Storage::disk($export->storage_disk);
        if (! $disk->exists($export->file_path)) {
            throw new WalletNotFoundException;
        }

        return $disk->download($export->file_path, 'wallet-'.$export->export_type.'-'.$publicId.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    // --- Lifecycle (freeze/unfreeze/close) used by Tenant/Admin controllers ---

    public function freeze(WalletAccountStatusCommand $command): array
    {
        return $this->changeFreeze($command, true);
    }

    public function unfreeze(WalletAccountStatusCommand $command): array
    {
        return $this->changeFreeze($command, false);
    }

    private function changeFreeze(WalletAccountStatusCommand $command, bool $freeze): array
    {
        return DB::transaction(function () use ($command, $freeze): array {
            $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            $field = $command->compliance ? 'compliance_frozen_at' : 'tenant_frozen_at';
            if (! in_array($account->status, [WalletAccountStatus::ACTIVE, WalletAccountStatus::FROZEN], true)
                || (! $freeze && $account->{$field} === null)) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-state-conflict');
            }
            $account->{$field} = $freeze ? ($account->{$field} ?? now()) : null;
            $frozen = $account->tenant_frozen_at !== null || $account->compliance_frozen_at !== null;
            $previous = $account->status;
            $target = $frozen ? WalletAccountStatus::FROZEN : WalletAccountStatus::ACTIVE;
            $this->applyTransition($account, $command, $target, 'frozen_at', $freeze ? 'freeze' : 'unfreeze', ! $frozen);
            if ($previous !== $target) {
                DB::afterCommit(fn () => event($frozen
                    ? new WalletAccountFrozen($command->tenantId, (string) $account->public_id, null, now(), [])
                    : new WalletAccountUnfrozen($command->tenantId, (string) $account->public_id, null, now(), [])));
            }

            return ['account' => $this->lifecycleAccount($account->fresh())];
        }, 3);
    }

    public function abortClosing(WalletAccountStatusCommand $command): array
    {
        return $this->transition($command, [WalletAccountStatus::CLOSING], WalletAccountStatus::ACTIVE, 'closing_at', 'abort-closing', true);
    }

    public function beginClosing(WalletAccountStatusCommand $command): array
    {
        return $this->transition(
            $command,
            [WalletAccountStatus::ACTIVE],
            WalletAccountStatus::CLOSING,
            'closing_at',
            action: 'begin-closing',
        );
    }

    public function close(WalletAccountStatusCommand $command): array
    {
        return DB::transaction(function () use ($command): array {
            DB::table('tenants')->where('id', $command->tenantId)->lockForUpdate()->firstOrFail();
            $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            if ($account->status !== WalletAccountStatus::CLOSING || ! $this->canClose($account)) {
                throw WalletStateConflictException::forCode('wallet-close-blocked', 'wallet::app.wallet-close-blocked');
            }

            $this->applyTransition($account, $command, WalletAccountStatus::CLOSED, 'closed_at', 'close');
            DB::afterCommit(fn () => event(new WalletAccountClosed($command->tenantId, (string) $account->public_id, null, now(), [])));

            return ['account' => $this->lifecycleAccount($account->fresh())];
        }, 3);
    }

    private function canClose(WalletAccount $account): bool
    {
        $tenant = (int) $account->tenant_id;
        $id = (int) $account->id;
        DB::table('wallet_adjustment_requests')->where('tenant_id', $tenant)->where('wallet_account_id', $id)
            ->where('status', 1)->where('expires_at', '<=', now())->update(['status' => 5, 'decided_at' => now(), 'updated_at' => now()]);

        return Money::eq((string) $account->balance, '0.00')
            && Money::eq((string) $account->held_balance, '0.00')
            && ! $this->hasOutstandingWalletObligation($account)
            && ! $this->reconciliation->reconcileAccount($tenant, $id)
            && $this->adjustments->countPendingForAccount($tenant, $id) === 0
            && $this->cases->countBlockingForAccount($tenant, $id) === 0;
    }

    private function hasOutstandingWalletObligation(WalletAccount $account): bool
    {
        $tenant = (int) $account->tenant_id;
        $orders = Order::query()->where('tenant_id', $tenant)
            ->where('user_id', $account->user_id)->where('currency_id', $account->currency_id);
        $walletOrders = (clone $orders)->where('wallet_total', '>', 0);
        $walletOrderIds = (clone $walletOrders)->select('id');
        $orderIds = (clone $orders)->select('id');
        $refunds = DB::table('refunds')->where('tenant_id', $tenant)->where('currency_id', $account->currency_id)
            ->whereIn('order_id', $orderIds)->whereIn('status', [
                RefundStatus::PENDING->value,
                RefundStatus::MANUAL_PENDING->value,
            ])->where(fn ($q) => $q->where('destination', RefundDestination::WALLET->value)
            ->orWhere('funding_rail', RefundFundingRail::WALLET->value)
            ->orWhere(fn ($legacy) => $legacy->whereNull('funding_rail')->whereIn('order_id', $walletOrderIds)));
        $returns = DB::table('return_requests')->where('tenant_id', $tenant)->where('user_id', $account->user_id)
            ->whereIn('order_id', $orderIds)->whereIn('status', [
                ReturnStatus::PENDING->value, ReturnStatus::APPROVED->value,
                ReturnStatus::RECEIVED->value, ReturnStatus::RESTOCKED->value,
            ])->where(fn ($q) => $q->where('requested_refund_method', ReturnRefundMethod::STORE_CREDIT->value)
            ->orWhere('refund_method', ReturnRefundMethod::STORE_CREDIT->value)->orWhereIn('order_id', $walletOrderIds));
        if ($refunds->exists() || $returns->exists()) {
            return true;
        }
        $tenders = DB::table('order_wallet_payments')->where('tenant_id', $tenant)->where('wallet_account_id', $account->id);
        if ((clone $tenders)->whereIn('status', [OrderWalletPaymentStatus::RESERVED->value,
            OrderWalletPaymentStatus::RECOVERY_REQUIRED->value])->exists()) {
            return true;
        }
        $captured = (clone $tenders)->where('status', OrderWalletPaymentStatus::CAPTURED->value)
            ->whereColumn('captured_amount', '>', 'restored_amount')->select('order_id');
        $terminalStatuses = [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value];
        if ((clone $walletOrders)->whereNotIn('status', $terminalStatuses)->where(fn ($q) => $q->whereNull('settlement_completed_at')
            ->orWhereNotNull('settlement_review_at')->orWhereNotNull('wallet_settlement_blocked_at'))->exists()) {
            return true;
        }
        // A delivered order may still have a returnable wallet-funded item. Use the return module's delivery and policy clock.
        foreach ((clone $walletOrders)->whereIn('id', $captured)->lazyById(100) as $order) {
            if ($order->status !== OrderStatus::DELIVERED) {
                return true;
            }
            $eligibility = app(ReturnServiceInterface::class)->checkEligibility($order, [], $tenant);
            if ($eligibility['reasons'] === [] && in_array(true, array_column($eligibility['lines'], 'eligible'), true)) {
                return true;
            }
        }

        return app(WalletCashbackRepository::class)->hasOutstandingEntitlement($account);
    }

    private function transition(WalletAccountStatusCommand $command, array $allowedFrom, WalletAccountStatus $target, string $timestampColumn, string $action, bool $clear = false): array
    {
        return DB::transaction(function () use ($command, $allowedFrom, $target, $timestampColumn, $action, $clear): array {
            if ($target === WalletAccountStatus::CLOSING) {
                DB::table('tenants')->where('id', $command->tenantId)->lockForUpdate()->firstOrFail();
            }
            $account = $this->accounts->findByPublicId($command->tenantId, $command->accountPublicId, lock: true);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            if ($target === WalletAccountStatus::CLOSING && ! $this->canClose($account)) {
                throw WalletStateConflictException::forCode('wallet-close-blocked', 'wallet::app.wallet-close-blocked');
            }
            if (! in_array($account->status, $allowedFrom, true)) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-state-conflict');
            }

            $this->applyTransition($account, $command, $target, $timestampColumn, $action, $clear);

            if ($target === WalletAccountStatus::FROZEN) {
                DB::afterCommit(fn () => event(new WalletAccountFrozen($command->tenantId, (string) $account->public_id, null, now(), [])));
            } elseif ($target === WalletAccountStatus::ACTIVE && $action === 'unfreeze') {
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

        $before = $account->status;
        $account->update($update);

        $this->audit->record(
            tenantId: $command->tenantId,
            action: "wallet.account.{$action}",
            beforeStatus: (string) $before->value,
            afterStatus: (string) $target->value,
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
            'compliance_frozen_at' => $account->compliance_frozen_at,
            'tenant_frozen_at' => $account->tenant_frozen_at,
            'frozen_at' => $account->frozen_at?->toIso8601String(),
            'closing_at' => $account->closing_at?->toIso8601String(),
            'closed_at' => $account->closed_at?->toIso8601String(),
        ];
    }
}
