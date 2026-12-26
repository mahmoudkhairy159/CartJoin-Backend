<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Tests\TestCase;

/**
 * `GET /api/admin/v1/wallet/overview/insights`.
 *
 * The endpoint is additive and reuses `wallet.overview.show`, so the gate, the
 * optional tenant/currency scope, the envelope shape and the
 * money-as-string contract are all pinned here.
 */
final class WalletOverviewInsightsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/v1/wallet/overview/insights';

    protected function setUp(): void
    {
        parent::setUp();
        // The aggregate is cached on its scope; an array store per test keeps
        // one case's figures out of the next one's assertions.
        config(['cache.default' => 'array']);
    }

    public function test_admin_without_the_overview_permission_is_denied(): void
    {
        $response = $this->actingAs($this->admin(granted: false), 'admin-api')->getJson(self::URL);

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
        $response->assertJsonPath('success', false);
    }

    public function test_overview_counts_each_scoped_status_in_one_query(): void
    {
        $this->seedReferenceData();
        $this->account(1, '10.50', '0.00', WalletAccountStatus::FROZEN);
        $this->account(2, '0.00', '0.00', WalletAccountStatus::CLOSED);
        $this->account(1, '2.00', '0.00', WalletAccountStatus::ACTIVE, currencyId: 2);
        $this->actingAs($this->admin(granted: true), 'admin-api');
        $url = '/api/admin/v1/wallet/overview';
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->getJson($url.'?tenant_id=1&currency_id=1')->assertOk()
                ->assertJsonPath('data.total_accounts', 1)
                ->assertJsonPath('data.frozen_accounts', 1)
                ->assertJsonPath('data.closed_accounts', 0)
                ->assertJsonPath('data.total_available', '10.50');
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.total_accounts', 3)
            ->assertJsonPath('data.total_available', null)
            ->assertJsonPath('data.closed_accounts', 1);
        $this->getJson($url.'?tenant_id=2&currency_id=2')->assertOk()
            ->assertJsonPath('data.total_accounts', 0)
            ->assertJsonPath('data.frozen_accounts', 0)
            ->assertJsonPath('data.closed_accounts', 0)
            ->assertJsonPath('data.total_available', '0.00');
        $this->assertCount(3, array_filter($queries, static fn (array $entry): bool => str_contains($entry['query'], 'wallet_accounts') || str_contains($entry['query'], 'wallet_reconciliation_cases')
        ), 'One query each for currency balances, account totals and unresolved cases.');
    }

    public function test_it_returns_every_insight_section(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')->getJson(self::URL);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure([
            'data' => [
                'by_currency' => [
                    ['currency_id', 'currency_code', 'posted_liability', 'held_amount', 'available_liability', 'accounts'],
                ],
                'by_status' => [['status', 'accounts', 'posted_liability', 'held_amount']],
                'ledger_volume' => [
                    'days',
                    'from',
                    'to',
                    'buckets' => [['bucket', 'credit_amount', 'debit_amount', 'credit_count', 'debit_count']],
                    'totals' => ['credit_amount', 'debit_amount', 'credit_count', 'debit_count', 'net_amount'],
                ],
                'hold_pressure' => [
                    'active_holds', 'active_amount', 'expiring_24h', 'expiring_24h_amount',
                    'overdue', 'overdue_amount', 'pending_adjustments', 'pending_adjustment_amount',
                ],
                'top_balances' => [['public_id', 'tenant_id', 'tenant_name', 'currency_code', 'balance', 'held_balance', 'status']],
                'cases' => ['by_severity', 'by_type', 'oldest_detected_at'],
                'as_of',
            ],
        ]);
    }

    /** Every status of the enum is present, so ACTIVE and CLOSING stop being invisible. */
    public function test_status_breakdown_covers_every_account_status(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')->getJson(self::URL);

        $statuses = array_column($response->json('data.by_status'), 'status');
        foreach (WalletAccountStatus::cases() as $status) {
            $this->assertContains($status->value, $statuses);
        }
    }

    /** DECIMAL(10,2) is a string end-to-end — never a float on the wire. */
    public function test_money_figures_are_two_decimal_strings(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')->getJson(self::URL);

        $this->assertNotEmpty($response->json('data.by_currency'));
        foreach ($response->json('data.by_currency') as $row) {
            $this->assertIsString($row['posted_liability']);
            $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $row['posted_liability']);
            $this->assertIsString($row['available_liability']);
        }
        $this->assertIsString($response->json('data.hold_pressure.active_amount'));
        $this->assertIsString($response->json('data.ledger_volume.totals.credit_amount'));
    }

    /** Gap days are filled server-side: `days` buckets, always, in order. */
    public function test_ledger_volume_fills_gap_days(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')
            ->getJson(self::URL.'?days=7');

        $buckets = $response->json('data.ledger_volume.buckets');
        $this->assertCount(7, $buckets);
        $this->assertSame(7, $response->json('data.ledger_volume.days'));
        $this->assertSame(
            array_column($buckets, 'bucket'),
            collect($buckets)->pluck('bucket')->sort()->values()->all(),
        );
    }

    public function test_tenant_scope_narrows_the_aggregate(): void
    {
        $this->seedWalletData();

        // One admin, two requests: `admins.phone` and `admins.email` are
        // unique, so creating a second granted admin in the same test is a
        // constraint violation rather than a second actor.
        $admin = $this->admin(granted: true);
        $all = $this->actingAs($admin, 'admin-api')->getJson(self::URL);
        $scoped = $this->actingAs($admin, 'admin-api')->getJson(self::URL.'?tenant_id=1');

        $totalAccounts = static fn (array $rows): int => array_sum(array_column($rows, 'accounts'));

        $this->assertGreaterThan(
            $totalAccounts($scoped->json('data.by_status')),
            $totalAccounts($all->json('data.by_status')),
        );
        foreach ($scoped->json('data.top_balances') as $row) {
            $this->assertSame(1, $row['tenant_id']);
        }
    }

    /**
     * The arithmetic of all six queries against a known fixture.
     *
     * Two accounts on one currency (400.00 + 150.00 posted, 25.00 held), one
     * credit and one debit posted today, one ACTIVE hold already past
     * `expires_at`, one PENDING adjustment and one HIGH open case.
     */
    public function test_every_section_reports_the_seeded_figures(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')->getJson(self::URL);
        $response->assertOk();

        // --- WalletLiabilityByCurrencyQuery -------------------------------
        $currency = $response->json('data.by_currency');
        $this->assertCount(1, $currency);
        $this->assertSame('SAR', $currency[0]['currency_code']);
        $this->assertSame('550.00', $currency[0]['posted_liability']);
        $this->assertSame('25.00', $currency[0]['held_amount']);
        $this->assertSame('525.00', $currency[0]['available_liability']);
        $this->assertSame(2, $currency[0]['accounts']);

        // --- WalletAccountStatusBreakdownQuery ----------------------------
        $byStatus = collect($response->json('data.by_status'))->keyBy('status');
        $this->assertSame(1, $byStatus[WalletAccountStatus::ACTIVE->value]['accounts']);
        $this->assertSame('400.00', $byStatus[WalletAccountStatus::ACTIVE->value]['posted_liability']);
        // CLOSING was previously invisible on the flat overview.
        $this->assertSame(1, $byStatus[WalletAccountStatus::CLOSING->value]['accounts']);
        $this->assertSame('150.00', $byStatus[WalletAccountStatus::CLOSING->value]['posted_liability']);
        // An empty status still reports a zeroed row, so the split sums back.
        $this->assertSame(0, $byStatus[WalletAccountStatus::FROZEN->value]['accounts']);
        $this->assertSame('0.00', $byStatus[WalletAccountStatus::FROZEN->value]['held_amount']);

        // --- WalletLedgerVolumeQuery --------------------------------------
        $volume = $response->json('data.ledger_volume');
        $this->assertCount(30, $volume['buckets']);
        $this->assertSame(now()->format('Y-m-d'), $volume['to']);
        $today = collect($volume['buckets'])->firstWhere('bucket', now()->format('Y-m-d'));
        // Direction is split on creditValues(): GOODWILL_CREDIT credits,
        // CHECKOUT_DEBIT debits.
        $this->assertSame('400.00', $today['credit_amount']);
        $this->assertSame('25.00', $today['debit_amount']);
        $this->assertSame(1, $today['credit_count']);
        $this->assertSame(1, $today['debit_count']);
        $this->assertSame('400.00', $volume['totals']['credit_amount']);
        $this->assertSame('25.00', $volume['totals']['debit_amount']);
        $this->assertSame('375.00', $volume['totals']['net_amount']);

        // --- WalletHoldPressureQuery --------------------------------------
        $holds = $response->json('data.hold_pressure');
        $this->assertSame(1, $holds['active_holds']);
        $this->assertSame('25.00', $holds['active_amount']);
        // The seeded hold expired an hour ago: overdue, not expiring-soon.
        $this->assertSame(1, $holds['overdue']);
        $this->assertSame('25.00', $holds['overdue_amount']);
        $this->assertSame(0, $holds['expiring_24h']);
        $this->assertSame('0.00', $holds['expiring_24h_amount']);
        $this->assertSame(1, $holds['pending_adjustments']);
        $this->assertSame('10.00', $holds['pending_adjustment_amount']);

        // --- WalletTopBalancesQuery ---------------------------------------
        $top = $response->json('data.top_balances');
        $this->assertCount(2, $top);
        $this->assertSame(['400.00', '150.00'], array_column($top, 'balance'));
        $this->assertSame(['Northwind', 'Contoso'], array_column($top, 'tenant_name'));
        $this->assertSame(WalletAccountStatus::ACTIVE->value, $top[0]['status']);

        // --- WalletCaseBreakdownQuery -------------------------------------
        $cases = $response->json('data.cases');
        $bySeverity = collect($cases['by_severity'])->keyBy('severity');
        $this->assertSame(1, $bySeverity[WalletReconciliationSeverity::HIGH->value]['cases']);
        $this->assertSame(0, $bySeverity[WalletReconciliationSeverity::LOW->value]['cases']);
        $this->assertSame(
            [['case_type' => WalletReconciliationCaseType::BALANCE_DRIFT->value, 'cases' => 1]],
            $cases['by_type'],
        );
        $this->assertNotNull($cases['oldest_detected_at']);
    }

    /**
     * A currency filter must narrow every money section, not just the tiles.
     * Currency 2 has no accounts at all in the fixture.
     */
    public function test_currency_scope_narrows_every_section(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')
            ->getJson(self::URL.'?currency_id=2');

        $response->assertOk();
        $this->assertSame([], $response->json('data.by_currency'));
        $this->assertSame([], $response->json('data.top_balances'));
        $this->assertSame(0, $response->json('data.hold_pressure.active_holds'));
        $this->assertSame('0.00', $response->json('data.hold_pressure.active_amount'));
        // Empty status rows are still emitted, all zeroed.
        $this->assertCount(4, $response->json('data.by_status'));
        $this->assertSame(
            0,
            array_sum(array_column($response->json('data.by_status'), 'accounts')),
        );
    }

    /** No PII on a platform-finance screen: the account is identified by UUID. */
    public function test_top_balances_carry_no_customer_identity(): void
    {
        $this->seedWalletData();

        $response = $this->actingAs($this->admin(granted: true), 'admin-api')->getJson(self::URL);

        $rows = $response->json('data.top_balances');
        // Guard against a vacuous pass: an empty list would satisfy the loop.
        $this->assertNotEmpty($rows);
        $this->assertSame('400.00', $rows[0]['balance']);
        $this->assertSame('Northwind', $rows[0]['tenant_name']);

        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('user_id', $row);
            $this->assertArrayNotHasKey('user_name', $row);
            $this->assertArrayNotHasKey('email', $row);
            $this->assertNotNull($row['public_id']);
        }
    }

    /**
     * The 422 body is the documented platform-wide error envelope —
     * `{success, statusCode, message, errors}` — as emitted by
     * `BaseModule\App\Http\Requests\BaseFormRequest::failedValidation()`.
     *
     * `success` is asserted deliberately: it was the one key 422s used to
     * omit, so a client branching on it saw `undefined` for validation errors
     * alone. Several of this module's own FormRequests still omit it and are
     * the stale outlier, not the standard — pinning it here stops this
     * endpoint from drifting back to the old shape.
     */
    public function test_it_rejects_an_out_of_range_window(): void
    {
        $response = $this->actingAs($this->admin(granted: true), 'admin-api')
            ->getJson(self::URL.'?days=400');

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonPath('message', __('wallet::app.validation-error-message'));
        $response->assertJsonStructure(['success', 'statusCode', 'message', 'errors' => ['days']]);
    }

    public function test_it_rejects_a_window_below_the_floor(): void
    {
        $response = $this->actingAs($this->admin(granted: true), 'admin-api')
            ->getJson(self::URL.'?days=1&limit=99');

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonStructure(['errors' => ['days', 'limit']]);
    }

    private function admin(bool $granted): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? ['wallet.overview.show'] : [],
        ]);

        return Admin::create([
            'name' => $granted ? 'Wallet Insights Admin' : 'Wallet Denied Admin',
            'username' => $granted ? 'wallet_insights' : 'wallet_denied',
            'email' => ($granted ? 'wallet-insights' : 'wallet-denied').'@example.test',
            'phone' => $granted ? '3100000001' : '3100000002',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    /**
     * Two tenants, two accounts, a credit and a debit, one overdue hold, one
     * pending adjustment and one open case — enough for every section to have
     * a non-empty row without reaching for factories the module does not ship.
     */
    private function seedWalletData(): void
    {
        // `by_currency` and `top_balances` JOIN `currencies`, and
        // `top_balances` resolves the tenant's translated name through the
        // Tenant model. Without these two parents both sections come back
        // empty and every row assertion below passes vacuously.
        $this->seedReferenceData();

        $accountOne = $this->account(tenantId: 1, balance: '400.00', held: '25.00', status: WalletAccountStatus::ACTIVE);
        $accountTwo = $this->account(tenantId: 2, balance: '150.00', held: '0.00', status: WalletAccountStatus::CLOSING);

        $this->ledgerEntry($accountOne, WalletLedgerEntryType::GOODWILL_CREDIT, '400.00');
        $this->ledgerEntry($accountOne, WalletLedgerEntryType::CHECKOUT_DEBIT, '25.00');

        DB::table('wallet_holds')->insert([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => $accountOne,
            'currency_id' => 1,
            'amount' => '25.00',
            'status' => WalletHoldStatus::ACTIVE->value,
            'idempotency_key' => 'hold-1',
            'source_event_key' => 'hold-source-1',
            'payload_hash' => str_repeat('a', 64),
            'expires_at' => now()->subHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('wallet_adjustment_requests')->insert([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => $accountOne,
            'currency_id' => 1,
            'amount' => '10.00',
            // NOT NULL with no default; the column is the int-backed
            // WalletAdjustmentDirection.
            'direction' => WalletAdjustmentDirection::CREDIT->value,
            'status' => WalletAdjustmentStatus::PENDING->value,
            'reason_code' => 'goodwill',
            'note' => 'Pending review.',
            'idempotency_key' => 'adj-1',
            'payload_hash' => str_repeat('b', 64),
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('wallet_reconciliation_cases')->insert([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => $accountOne,
            'case_type' => WalletReconciliationCaseType::BALANCE_DRIFT->value,
            'severity' => WalletReconciliationSeverity::HIGH->value,
            'status' => WalletReconciliationStatus::OPEN->value,
            'deduplication_key' => 'case-1',
            'evidence' => json_encode(['drift' => '1.00']),
            'detected_at' => now()->subDays(3),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        // Keeps the "narrowing actually narrows" assertion honest.
        $this->assertNotSame($accountOne, $accountTwo);
    }

    /** The two parent tables the insight queries join or resolve against. */
    private function seedReferenceData(): void
    {
        foreach ([1 => 'SAR', 2 => 'USD'] as $id => $code) {
            DB::table('currencies')->insertOrIgnore([
                'id' => $id,
                'code' => $code,
                'symbol' => $code,
                'exchange_rate' => 1,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ([1 => 'Northwind', 2 => 'Contoso'] as $id => $name) {
            DB::table('tenants')->insertOrIgnore([
                'id' => $id,
                'code' => 'T'.$id,
                'type' => 1,
                'is_active' => 1,
                'email' => 'tenant'.$id.'@example.test',
                'phone' => '55500000'.$id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // Tenant display names live in the translation relation, not on
            // the tenants table.
            DB::table('tenant_translations')->insertOrIgnore([
                'tenant_id' => $id,
                'locale' => 'en',
                'name' => $name,
                'slug' => strtolower($name),
            ]);
        }
    }

    private function account(int $tenantId, string $balance, string $held, WalletAccountStatus $status, int $currencyId = 1): int
    {
        return (int) DB::table('wallet_accounts')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'user_id' => $tenantId,
            'currency_id' => $currencyId,
            'balance' => $balance,
            'held_balance' => $held,
            'status' => $status->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ledgerEntry(int $accountId, WalletLedgerEntryType $type, string $amount): void
    {
        DB::table('wallet_ledger_entries')->insert([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'wallet_account_id' => $accountId,
            'currency_id' => 1,
            'entry_type' => $type->value,
            'amount' => $amount,
            'balance_before' => '0.00',
            'balance_after' => $amount,
            'idempotency_key' => 'ledger-'.$type->value,
            'source_event_key' => 'ledger-source-'.$type->value,
            'payload_hash' => str_repeat('c', 64),
            'created_at' => now(),
        ]);
    }
}
