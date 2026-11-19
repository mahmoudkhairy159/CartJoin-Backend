<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Contracts\PriceListCsvServiceInterface;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Jobs\RunPriceListCsv;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class PriceListCsvTest extends TestCase
{
    use CreatesActiveVariant;
    use RefreshDatabase;

    private const ROOT = '/api/tenant/v1/price-lists';

    public function test_dry_run_preserves_the_draft_until_an_idempotent_apply_writes_all_breaks(): void
    {
        Bus::fake([RunPriceListCsv::class]);
        $tenant = Tenant::factory()->create();
        $this->asStaff($tenant);
        $draft = $this->createDraft();
        $path = self::ROOT.'/'.$draft['price_list_id'].'/draft/imports';
        $variant = $this->createActiveVariant($tenant->id);
        $row = $variant->sku;

        $id = $this->import($path, $draft['revision'], "sku,min_quantity,price\n{$row},1,12.50\n{$row},1000,9.25\n")
            ->assertAccepted()->assertJsonPath('data.status', 'queued')->json('data.id');
        Bus::assertDispatched(RunPriceListCsv::class, fn (RunPriceListCsv $job): bool => $job->runId === $id && $job->queue === 'imports');
        $this->postJson($path.'/'.$id.'/apply', ['expected_revision' => $draft['revision']])->assertConflict();
        $this->runJob($tenant, $id);
        $this->getJson($path.'/'.$id)->assertOk()->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.row_count', 2)->assertJsonPath('data.error_count', 0);
        $this->assertDatabaseCount('price_list_version_items', 0);

        $appliedRevision = $this->postJson($path.'/'.$id.'/apply', ['expected_revision' => $draft['revision']])
            ->assertOk()->assertJsonPath('data.status', 'applied')->json('data.applied_revision');
        $this->assertGreaterThan($draft['revision'], $appliedRevision);
        $this->postJson($path.'/'.$id.'/apply', ['expected_revision' => $draft['revision']])
            ->assertOk()->assertJsonPath('data.applied_revision', $appliedRevision);
        $this->assertDatabaseCount('price_list_version_items', 2);
        $this->assertDatabaseHas('price_list_version_items', ['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '12.50']);
        $this->assertDatabaseHas('price_list_version_items', ['variant_id' => $variant->id, 'min_quantity' => 1000, 'price' => '9.25']);
        $this->assertDatabaseCount('price_list_items', 0);
    }

    public function test_invalid_and_stale_dry_runs_cannot_update_the_draft(): void
    {
        Bus::fake([RunPriceListCsv::class]);
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $this->asStaff($tenant);
        $draft = $this->createDraft();
        $draftPath = self::ROOT.'/'.$draft['price_list_id'].'/draft';
        $path = $draftPath.'/imports';
        $sku = $this->createActiveVariant($tenant->id)->sku;
        $foreignSku = $this->createActiveVariant($otherTenant->id)->sku;
        $this->postJson($path, ['expected_revision' => $draft['revision']])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $invalid = $this->import($path, $draft['revision'], "sku,min_quantity,price\n{$sku},1,2\n{$sku},1,3\n{$foreignSku},1,4\n{$sku},+1,3\n{$sku},1001,3\n")
            ->assertAccepted()->json('data.id');
        $this->runJob($tenant, $invalid);
        $this->getJson($path.'/'.$invalid)->assertOk()->assertJsonPath('data.status', 'invalid')
            ->assertJsonPath('data.error_count', 4)->assertJsonPath('data.errors.0.row', 3)
            ->assertJsonPath('data.errors.1.row', 4)->assertJsonPath('data.errors.2.row', 5)
            ->assertJsonPath('data.errors.3.row', 6);
        $this->postJson($path.'/'.$invalid.'/apply', ['expected_revision' => $draft['revision']])->assertConflict();

        $stale = $this->import($path, $draft['revision'], "sku,min_quantity,price\n{$sku},5,3.15\n")
            ->assertAccepted()->json('data.id');
        $this->runJob($tenant, $stale);
        $current = $this->putJson($draftPath, ['expected_revision' => $draft['revision'], 'priority' => 5])->assertOk()->json('data.revision');
        $this->postJson($path.'/'.$stale.'/apply', ['expected_revision' => $draft['revision']])
            ->assertConflict()->assertJsonPath('data.current_revision', $current);
        $this->assertDatabaseCount('price_list_version_items', 0);
    }

    public function test_export_download_is_private_and_escaped_for_spreadsheets(): void
    {
        Bus::fake([RunPriceListCsv::class]);
        $tenant = Tenant::factory()->create();
        $this->postJson(self::ROOT.'/1/draft/exports', ['expected_revision' => 1])->assertUnauthorized();
        $editor = $this->asStaff($tenant);
        $draft = $this->createDraft();
        $draftPath = self::ROOT.'/'.$draft['price_list_id'].'/draft';
        $path = $draftPath.'/exports';
        $variant = $this->createActiveVariant($tenant->id);
        $variant->forceFill(['sku' => '=SAMPLE'])->save();
        $revision = $this->postJson($draftPath.'/items', ['expected_revision' => $draft['revision'], 'items' => [
            ['variant_id' => $variant->id, 'min_quantity' => 5, 'price' => '8.25'],
        ]])->assertOk()->json('data.revision');

        $reader = $this->asStaff($tenant, ['price_lists.show']);
        $this->postJson($draftPath.'/imports', ['expected_revision' => $revision])->assertForbidden();
        $id = $this->postJson($path, ['expected_revision' => $revision])->assertAccepted()->json('data.id');
        Bus::assertDispatched(RunPriceListCsv::class, fn (RunPriceListCsv $job): bool => $job->runId === $id && $job->queue === 'exports');
        $this->getJson($path.'/'.$id.'/download')->assertNotFound();
        $this->runJob($tenant, $id);
        $this->getJson($path.'/'.$id)->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.row_count', 1);

        $this->actingAs($editor, 'tenant-api');
        $this->getJson($path.'/'.$id.'/download')->assertNotFound();
        $this->asStaff(Tenant::factory()->create());
        $this->getJson($path.'/'.$id)->assertNotFound();

        $this->actingAs($reader, 'tenant-api');
        $response = $this->get($path.'/'.$id.'/download')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame("sku,min_quantity,price\n'=SAMPLE,5,8.25\n", $response->streamedContent());

        $this->travel(25)->hours();
        $this->getJson($path.'/'.$id.'/download')->assertNotFound();
    }

    private function createDraft(): array
    {
        $currency = Currency::factory()->create(['is_active' => 1]);

        return $this->postJson(self::ROOT.'/drafts', [
            'name' => 'CSV test list',
            'currency_id' => $currency->id,
            'audience_type' => PriceListAudience::TENANT_WIDE->value,
        ])->assertCreated()->json('data');
    }

    private function asStaff(Tenant $tenant, ?array $permissions = null): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => $permissions === null ? 1 : 2,
            'permissions' => $permissions,
        ]);
        $staff = TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api');

        return $staff;
    }

    private function import(string $path, int $revision, string $csv): TestResponse
    {
        return $this->post($path, [
            'file' => UploadedFile::fake()->createWithContent('tiers.csv', $csv),
            'expected_revision' => $revision,
        ], ['Accept' => 'application/json']);
    }

    private function runJob(Tenant $tenant, string $runId): void
    {
        app(TenantContextInterface::class)->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
            fn () => app(PriceListCsvServiceInterface::class)->run($runId, $tenant->id));
    }
}
