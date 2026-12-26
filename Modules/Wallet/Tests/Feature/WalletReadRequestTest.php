<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Tests\TestCase;

final class WalletReadRequestTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        Queue::fake();
        $this->tenant = Tenant::factory()->create();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->currency = Currency::factory()->create();
        $id = app(WalletAccountServiceInterface::class)->resolveOrCreate($this->tenant->id, $this->buyer->id, $this->currency->id);
        $this->account = DB::table('wallet_accounts')->where('id', $id)->value('public_id');
    }

    public function test_authentication_takes_precedence_over_invalid_scope_or_pagination(): void
    {
        $this->getJson('/api/admin/v1/wallet/overview?tenantId[]=1')->assertUnauthorized();
        $this->getJson('/api/tenant/v1/wallet/accounts?perPage=0')->assertUnauthorized();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/wallet/accounts?page[]=1')->assertUnauthorized();
    }

    public function test_buyer_account_and_cashback_queries_are_scoped_and_validated(): void
    {
        $this->asBuyer($this->buyer);
        $this->getJson('/api/user/v1/wallet/accounts?currencyId=98765')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/user/v1/wallet/accounts?currency_id='.$this->currency->id.'&tenant_id=98765&user_id=98765&per_page=20')
            ->assertOk()->assertJsonPath('data.items.0.public_id', $this->account)->assertJsonPath('data.pagination.per_page', 20);
        $this->invalid('user', 'accounts?status=123&currencyId[]=2&perPage=0', ['status', 'currency_id', 'per_page']);
        $this->invalid('user', 'cashback?page[]=1', ['page']);
    }

    public function test_buyer_ledger_checks_ownership_before_dates_or_pagination(): void
    {
        $path = "accounts/{$this->account}/ledger";
        $this->asBuyer(User::factory()->create(['tenant_id' => $this->tenant->id]));
        $this->getJson('/api/user/v1/wallet/'.$path.'?page[]=0')->assertNotFound();
        $this->asBuyer($this->buyer);
        $this->invalid('user', $path.'?dateFrom=2026-02-01&dateTo=2026-01-01&entryType=999&page=0', ['date_to', 'entry_type', 'page']);
        $this->invalid('user', $path.'?date_from=2026-02-30', ['date_from']);
        $this->getJson('/api/user/v1/wallet/'.$path.'?dateFrom=2026-01-01%2015:10:00&dateTo=2026-01-01&entryType=15')->assertOk();
        $this->invalid('user', $path.'?dateFrom=2026-01-01%2015:10:00&dateTo=2026-01-01%2015:09:00', ['date_to']);
        $this->getJson('/api/user/v1/wallet/'.$path.'?date_from=2026-01-01&date_to=2026-01-01&entry_type=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_staff_lists_preserve_store_scope_and_normalize_filters(): void
    {
        $url = "accounts/{$this->account}/ledger";
        $this->staff(Tenant::factory()->create());
        $this->getJson('/api/tenant/v1/wallet/'.$url.'?entryType[]=3')->assertNotFound();
        $this->staff($this->tenant);
        $this->invalid('tenant', $url.'?entryType[]=3&date_to[]=1', ['entry_type', 'date_to']);
        $this->invalid('tenant', 'accounts?search[]=x&status=-1', ['search', 'status']);
        $this->invalid('tenant', 'adjustments?direction=555&status[]=2', ['direction', 'status']);
        $this->invalid('tenant', 'reconciliation-cases?caseType=1000&severity=0', ['case_type', 'severity']);
        $this->getJson('/api/tenant/v1/wallet/accounts?tenant_id=12345&currencyId='.$this->currency->id.'&perPage=999')
            ->assertOk()->assertJsonPath('data.items.0.public_id', $this->account)->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson('/api/tenant/v1/wallet/adjustments?direction=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 22);
        $this->getJson('/api/tenant/v1/wallet/reconciliation-cases?caseType=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_platform_filters_do_not_coerce_invalid_tenant_ids_to_global_scope(): void
    {
        $this->admin();
        $this->getJson('/api/admin/v1/wallet/overview')->assertOk()->assertJsonPath('data.total_accounts', 1);
        $this->getJson('/api/admin/v1/wallet/overview?tenantId=999')->assertOk()->assertJsonPath('data.total_accounts', 0);
        foreach (['tenantId=invalid', 'tenant_id=0', 'tenantId[]=2', 'tenantId=1&tenant_id=2', 'tenant_id='] as $query) {
            $this->invalid('admin', 'overview?'.$query, ['tenant_id']);
        }
        $this->invalid('admin', 'overview/insights?tenantId[]=1', ['tenant_id']);
        $this->invalid('admin', 'reconciliation-cases?caseType=900&status=0&search[]=bad', ['case_type', 'status', 'search']);
        $this->getJson('/api/admin/v1/wallet/reconciliation-cases?tenant_id=1&case_type=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_reconciliation_findings_are_validated_only_after_the_scoped_run_is_resolved(): void
    {
        $this->staff($this->tenant);
        $run = app(WalletReportingServiceInterface::class)->startRun($this->tenant->id, (string) Str::uuid())['run'];
        $path = 'reconciliation-runs/'.$run->public_id;
        $this->staff(Tenant::factory()->create());
        $this->getJson('/api/tenant/v1/wallet/'.$path.'?findings_page[]=1')->assertNotFound();
        $this->staff($this->tenant);
        $this->invalid('tenant', $path.'?findings_page[]=1', ['findings_page']);
        $this->invalid('tenant', 'reconciliation-runs?page=0', ['page']);
        $this->getJson('/api/tenant/v1/wallet/'.$path.'?findingsPage=2')->assertOk()->assertJsonPath('data.run.public_id', $run->public_id);
        $this->admin();
        $this->getJson('/api/admin/v1/wallet/'.$path.'?tenantId=999&findings_page=0')->assertNotFound();
        $this->invalid('admin', $path.'?tenant_id='.$this->tenant->id.'&findingsPage=0', ['findings_page']);
        $this->invalid('admin', 'reconciliation-runs?page[]=3', ['page']);
        $this->getJson('/api/admin/v1/wallet/reconciliation-runs?tenantId='.$this->tenant->id.'&page=2')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 25);
    }

    private function invalid(string $surface, string $path, array $fields): void
    {
        $this->getJson("/api/$surface/v1/wallet/$path")->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)->assertJsonValidationErrors($fields);
    }

    private function asBuyer(User $user): void
    {
        $this->actingAs($user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    private function staff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
    }

    private function admin(): void
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['wallet.overview.show', 'wallet.reconciliation.show']]);
        $this->actingAs(Admin::create([
            'name' => 'Wallet Admin', 'username' => 'wallet_test', 'email' => 'wallet@example.test',
            'phone' => '3100000001', 'password' => 'secret', 'role_id' => $role->id, 'is_active' => 1,
        ]), 'admin-api');
    }
}
