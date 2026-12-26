<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Adjustment\DecideWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Jobs\GenerateWalletExportJob;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Services\WalletCaseDesk;
use Modules\Wallet\App\Services\WalletReconciliationService;
use Modules\Wallet\App\Services\WalletReviewRuns;
use Tests\TestCase;

final class WalletReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function account(): WalletAccount
    {
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $currency = Currency::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $tenant->id]);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $customer->id, 'currency_id' => $currency->id, 'wallet_total' => '0.00']);

        return WalletAccount::create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'user_id' => $order->user_id, 'currency_id' => $order->currency_id,
            'status' => 1, 'balance' => '0.00', 'held_balance' => '0.00', 'lock_version' => 0]);
    }

    public function test_run_replay_preserves_cursor_and_verify_requires_corrected_source(): void
    {
        Queue::fake();
        $account = $this->account();
        $tenant = (int) $account->tenant_id;
        $account->update(['balance' => '7.25']);
        $runs = app(WalletReviewRuns::class);
        $checks = app(WalletReconciliationService::class);
        $key = (string) Str::uuid();
        $run = $runs->start($tenant, $key)['run']->public_id;
        self::assertTrue($runs->step($tenant, $run, $checks));
        self::assertFalse($runs->step($tenant, $run, $checks));
        self::assertSame($run, $runs->start($tenant, $key)['run']->public_id);
        $complete = $runs->show($tenant, $run)['run'];
        self::assertSame(1, (int) $complete->scanned_accounts);
        self::assertSame(1, (int) $complete->finding_count);
        $case = $complete->findings->first()->public_id;
        $desk = app(WalletCaseDesk::class);
        $command = ['request_key' => (string) Str::uuid(), 'revision' => 1, 'note' => 'Checked the original source.'];
        try {
            $desk->command($tenant, $case, 'verify', $command, TenantAdmin::class, 10);
            self::fail('A note cannot resolve a detected balance mismatch.');
        } catch (WalletStateConflictException $e) {
            self::assertSame('wallet-case-source-unresolved', $e->getErrorCode());
        }
        $account->update(['balance' => '0.00']);
        $result = $desk->command($tenant, $case, 'verify', $command, TenantAdmin::class, 10);
        self::assertSame(3, $result['case']['status']);
        $desk->command($tenant, $case, 'verify', $command, TenantAdmin::class, 10);
        self::assertSame(1, DB::table('wallet_reconciliation_case_events')->where('request_key', $command['request_key'])->count());
    }

    public function test_run_reports_a_tenant_ledger_row_missing_a_same_tenant_account(): void
    {
        Queue::fake();
        $foreign = $this->account();
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $row = DB::table('wallet_ledger_entries')->insertGetId(['public_id' => (string) Str::uuid(), 'tenant_id' => $tenant->id,
            'wallet_account_id' => $foreign->id, 'currency_id' => $foreign->currency_id, 'entry_type' => 3, 'amount' => '1.00',
            'balance_before' => '0.00', 'balance_after' => '1.00', 'idempotency_key' => 'misattributed', 'source_event_key' => 'misattributed',
            'payload_hash' => hash('sha256', 'misattributed'), 'created_at' => now()]);
        $runs = app(WalletReviewRuns::class);
        $checks = app(WalletReconciliationService::class);
        $id = $runs->start((int) $tenant->id, (string) Str::uuid())['run']->public_id;
        self::assertTrue($runs->step((int) $tenant->id, $id, $checks));
        self::assertFalse($runs->step((int) $tenant->id, $id, $checks));
        $run = $runs->show((int) $tenant->id, $id)['run'];
        self::assertSame(1, (int) $run->unowned_sources);
        $case = app(WalletCaseDesk::class)->detail((int) $tenant->id, $run->findings->first()->public_id)['case'];
        self::assertNull($case['account_public_id']);
        self::assertSame($row, $case['evidence']['source_id']);
    }

    public function test_correction_requires_approval_and_offsets_only_the_proven_difference(): void
    {
        $account = $this->account();
        $tenant = (int) $account->tenant_id;
        $source = DB::table('wallet_adjustment_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'tenant_id' => $tenant,
            'wallet_account_id' => $account->id, 'currency_id' => $account->currency_id, 'direction' => 1, 'amount' => '3.00',
            'status' => 3, 'reason_code' => 'support', 'note' => 'Original authorization', 'idempotency_key' => 'original',
            'payload_hash' => hash('sha256', 'original'), 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $entry = app(WalletLedgerServiceInterface::class)->credit(new CreditWalletData($tenant, (int) $account->id, (int) $account->currency_id,
            '2.00', WalletLedgerEntryType::MANUAL_CREDIT, 'posting', 'posting', hash('sha256', 'posting'), sourceType: 'wallet_adjustment_request', sourceId: $source));
        DB::table('wallet_adjustment_requests')->where('id', $source)->update(['ledger_entry_id' => $entry->id]);
        $checks = app(WalletReconciliationService::class);
        self::assertTrue($checks->reconcileAccount($tenant, (int) $account->id));
        $case = DB::table('wallet_reconciliation_cases')->where('tenant_id', $tenant)
            ->where('deduplication_key', 'wallet:11:'.$tenant.':'.$account->id.':adjustment:'.$source)->first();
        $desk = app(WalletCaseDesk::class);
        $proof = $desk->detail($tenant, $case->public_id)['case']['compensation'];
        self::assertSame(['amount' => '1.00', 'direction' => 1], $proof);
        $command = [...$proof, 'request_key' => (string) Str::uuid(), 'revision' => (int) $case->revision, 'reason_code' => 'correction', 'note' => 'Match original instruction'];
        $desk->command($tenant, $case->public_id, 'compensation-request', $command, TenantAdmin::class, 1);
        $desk->command($tenant, $case->public_id, 'compensation-request', $command, TenantAdmin::class, 1);
        self::assertSame('2.00', $account->fresh()->balance);
        $adjustment = DB::table('wallet_adjustment_requests')->where('tenant_id', $tenant)->where('idempotency_key', 'case:'.$command['request_key'])->firstOrFail();
        app(WalletAdjustmentServiceInterface::class)->approve(
            new DecideWalletAdjustmentData($tenant, $adjustment->public_id, 'Approved', TenantAdmin::class, 2));
        self::assertSame('3.00', $account->fresh()->balance);
        self::assertFalse($checks->reconcileAccount($tenant, (int) $account->id));
    }

    public function test_csv_round_trips_formula_text_and_records_auditable_truncation(): void
    {
        Queue::fake();
        Storage::fake('local');
        config(['wallet.export_disk' => 'local', 'wallet.export_row_limit' => 1]);
        $account = $this->account();
        $tenant = (int) $account->tenant_id;
        foreach (['=value,"quoted"', 'Second row'] as $note) {
            $key = (string) Str::uuid();
            app(WalletLedgerServiceInterface::class)->credit(new CreditWalletData($tenant, (int) $account->id,
                (int) $account->currency_id, '0.50', WalletLedgerEntryType::GOODWILL_CREDIT, $key, $key, hash('sha256', $key), description: $note));
        }
        $reports = app(WalletReportingServiceInterface::class);
        $report = $reports->liability($tenant)['rows'][0];
        self::assertSame('1.00', $report['credits']);
        self::assertSame('1.00', $report['closing_balance']);
        $exportId = $reports->requestExport($tenant, 'ledger', [])['public_id'];
        app()->call([new GenerateWalletExportJob($tenant, $exportId), 'handle']);
        $export = WalletExport::query()->where('tenant_id', $tenant)->where('public_id', $exportId)->firstOrFail();
        self::assertTrue($export->truncated);
        self::assertSame(1, $export->row_count);
        $csv = Storage::disk('local')->get($export->file_path);
        self::assertSame(hash('sha256', $csv), $export->checksum);
        [$header, $line] = explode("\r\n", $csv);
        $record = array_combine(str_getcsv($header, escape: ''), str_getcsv($line, escape: ''));
        self::assertSame("'=value,\"quoted\"", $record['description']);
    }
}
