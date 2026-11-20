<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Jobs\GenerateWalletExportJob;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Queries\WalletHistoryQuery;
use Tests\TestCase;

final class WalletReportingHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_queued_account_csv_uses_financial_and_status_evidence_at_its_cutoff(): void
    {
        Queue::fake();
        Storage::fake('local');
        config(['wallet.export_disk' => 'local']);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00 UTC'));
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $currency = Currency::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $id = app(WalletAccountServiceInterface::class)->resolveOrCreate($tenant->id, $user->id, $currency->id);
        $account = WalletAccount::findOrFail($id);
        $credit = function (string $amount) use ($tenant, $id, $currency): void {
            $key = (string) Str::uuid();
            app(WalletLedgerServiceInterface::class)->credit(new CreditWalletData($tenant->id, $id, $currency->id,
                $amount, WalletLedgerEntryType::GOODWILL_CREDIT, $key, $key, hash('sha256', $key)));
        };
        $credit('8.00');
        $this->travel(2)->seconds();
        $reports = app(WalletReportingServiceInterface::class);
        $exportId = $reports->requestExport($tenant->id, 'accounts', [])['public_id'];
        $credit('2.00');
        $reports->freeze(new WalletAccountStatusCommand($tenant->id, $account->public_id, 'review'));
        (new GenerateWalletExportJob($tenant->id, $exportId))->handle();
        $export = WalletExport::where('tenant_id', $tenant->id)->where('public_id', $exportId)->firstOrFail();
        [$header, $row] = explode("\r\n", Storage::disk('local')->get($export->file_path));
        $record = array_combine(str_getcsv($header, escape: ''), str_getcsv($row, escape: ''));
        self::assertSame('8.00', $record['balance']);
        self::assertSame('1', $record['status']);
        self::assertSame(0, $reports->liability($tenant->id)['rows'][0]['active_accounts']);

        DB::table('wallet_report_status_baselines')->insert(['tenant_id' => $tenant->id, 'source_kind' => 1,
            'source_id' => $id, 'status' => 2, 'observed_at' => now()]);
        $past = CarbonImmutable::parse('2026-11-20 12:00:01 UTC');
        self::assertNull(app(WalletHistoryQuery::class)->accounts($tenant->id, [], $past)->first()->status);
    }
}
