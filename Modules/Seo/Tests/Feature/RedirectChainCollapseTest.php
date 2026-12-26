<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Tenant\App\Models\Tenant;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * REQ-072-001 — redirect chain collapse + loop prevention.
 *
 * Two non-negotiable properties:
 *   1. No chain is ever more than one hop (A→B→C collapses to A→C).
 *   2. No redirect loop can ever be created (rejected at write time).
 */
final class RedirectChainCollapseTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private SeoServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(SeoServiceInterface::class);
    }

    public function test_creating_a_redirect_to_an_already_redirected_path_collapses_to_the_ultimate_destination(): void
    {
        $tenant = Tenant::factory()->create();

        // B -> C
        $this->service->createRedirect([
            'from_path' => '/b',
            'to_path' => '/c',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        // A -> B should collapse to A -> C (single hop).
        $a = $this->service->createRedirect([
            'from_path' => '/a',
            'to_path' => '/b',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        $this->assertSame('/c', $a->fresh()->to_path);
        $this->assertSame('/a', $a->fresh()->from_path);
    }

    public function test_introducing_a_new_redirect_re_collapses_existing_pointers(): void
    {
        $tenant = $this->tenantInContext();

        // A -> B
        $a = $this->service->createRedirect([
            'from_path' => '/a',
            'to_path' => '/b',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        // Now introduce B -> C. A should be re-collapsed to A -> C.
        $this->service->createRedirect([
            'from_path' => '/b',
            'to_path' => '/c',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        $this->assertSame('/c', $a->fresh()->to_path, 'A was not re-collapsed to the new ultimate destination.');
    }

    public function test_a_loop_is_rejected_at_creation_time(): void
    {
        $tenant = Tenant::factory()->create();

        // A -> B
        $this->service->createRedirect([
            'from_path' => '/a',
            'to_path' => '/b',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        // B -> A would loop. Expect rejection.
        try {
            $this->service->createRedirect([
                'from_path' => '/b',
                'to_path' => '/a',
                'type' => SeoRedirectType::MOVED_PERMANENTLY,
            ], (int) $tenant->id);
            $this->fail('Expected SeoValidationException for a loop.');
        } catch (SeoValidationException $e) {
            $this->assertSame('loop_detected', $e->reason);
        }

        // And the redirect was never persisted.
        $this->assertDatabaseMissing('seo_redirects', [
            'tenant_id' => $tenant->id,
            'from_path' => '/b',
            'to_path' => '/a',
        ]);
    }

    public function test_a_self_redirect_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();

        try {
            $this->service->createRedirect([
                'from_path' => '/x',
                'to_path' => '/x',
                'type' => SeoRedirectType::MOVED_PERMANENTLY,
            ], (int) $tenant->id);
            $this->fail('Expected SeoValidationException for a self-loop.');
        } catch (SeoValidationException $e) {
            $this->assertSame('loop_detected', $e->reason);
        }
    }

    public function test_a_duplicate_from_path_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();

        $this->service->createRedirect([
            'from_path' => '/dup',
            'to_path' => '/dest',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        try {
            $this->service->createRedirect([
                'from_path' => '/dup',
                'to_path' => '/other',
                'type' => SeoRedirectType::MOVED_PERMANENTLY,
            ], (int) $tenant->id);
            $this->fail('Expected SeoValidationException for a duplicate from_path.');
        } catch (SeoValidationException $e) {
            $this->assertSame('duplicate_from_path', $e->reason);
        }
    }

    public function test_redirects_are_isolated_per_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        // Tenant A owns /shared -> /a-dest
        $this->service->createRedirect([
            'from_path' => '/shared',
            'to_path' => '/a-dest',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenantA->id);

        // Tenant B can independently own /shared -> /b-dest
        $bRedirect = $this->service->createRedirect([
            'from_path' => '/shared',
            'to_path' => '/b-dest',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenantB->id);

        $this->assertSame('/b-dest', $bRedirect->fresh()->to_path);
        $this->assertSame(2, SeoRedirect::where('from_path', '/shared')->count(), 'Two tenants should each own the path independently.');
    }

    public function test_update_can_change_destination_and_re_collapses(): void
    {
        $tenant = $this->tenantInContext();

        $a = $this->service->createRedirect([
            'from_path' => '/a', 'to_path' => '/b', 'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);

        // Now make A point at /c directly via update.
        $updated = $this->service->updateRedirect($a->fresh(), [
            'to_path' => '/c',
        ]);

        $this->assertSame('/c', $updated->to_path);
    }

    public function test_rejected_chain_collapse_rolls_back_the_new_redirect(): void
    {
        $tenant = $this->tenantInContext();
        $create = fn (string $from, string $to) => $this->service->createRedirect([
            'from_path' => $from,
            'to_path' => $to,
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);
        $first = $create('/first', '/next');
        SeoRedirect::updating(fn () => false);
        try {
            $create('/next', '/last');
            $this->fail('Expected a rejected chain update to abort the write.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Unable to persist the redirect.', $error->getMessage());
        }
        $this->assertSame('/next', $first->fresh()->to_path);
        $this->assertDatabaseMissing('seo_redirects', ['tenant_id' => $tenant->id, 'from_path' => '/next']);
    }

    public function test_rejected_redirect_cannot_be_returned_as_a_new_rule(): void
    {
        $tenant = $this->tenantInContext();
        SeoRedirect::creating(fn () => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to persist the redirect.');
        $this->service->createRedirect([
            'from_path' => '/start',
            'to_path' => '/end',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);
    }

    public function test_hit_recording_only_counts_a_live_redirect_in_the_requested_store(): void
    {
        $other = Tenant::factory()->create();
        $tenant = $this->tenantInContext();
        $rule = $this->service->createRedirect([
            'from_path' => '/old-path',
            'to_path' => '/new-path',
            'type' => SeoRedirectType::MOVED_PERMANENTLY,
        ], (int) $tenant->id);
        $repository = app(SeoRedirectRepositoryInterface::class);
        $repository->recordHit((int) $other->id, $rule->id);
        $this->assertSame(0, (int) $rule->fresh()->hit_count);
        $repository->recordHit((int) $tenant->id, $rule->id);
        $rule->update(['is_active' => 0]);
        $repository->recordHit((int) $tenant->id, $rule->id);
        $this->assertSame(1, (int) $rule->fresh()->hit_count);
    }
}
