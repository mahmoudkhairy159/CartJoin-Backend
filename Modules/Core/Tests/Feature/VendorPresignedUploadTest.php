<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Tests\Concerns\InteractsWithApprovedVendorWorkspace;
use Tests\TestCase;

/**
 * REQ-062-004 / US3 — Vendor generates presigned upload URLs.
 *
 * Constitution Principle IV: vendor-api guard + vendorPermission:vendor.uploads.generate.
 * Returns the same payload shape as the admin/tenant/user surfaces. Reuses the
 * existing generic S3 key shape (no vendor namespacing — deferred per Q2).
 *
 * NOTE: uses RefreshDatabase — see VendorColorReadTest note on the repo-wide
 * migration-ordering test-infra gap. S3 presigning is a local crypto op (no
 * live S3 call), but filesystems.disks.s3 config must be present.
 */
class VendorPresignedUploadTest extends TestCase
{
    use InteractsWithApprovedVendorWorkspace;
    use RefreshDatabase;

    private function validSinglePayload(): array
    {
        return [
            'upload_group_uuid' => '11111111-1111-1111-1111-111111111111',
            // The vendor surface allows Vendor and VendorDocument. A single
            // file needs its exact size for the upload signature.
            'model' => 'Vendor',
            'file_name' => 'logo.png',
            'file_type' => 'image/png',
            'file_size' => 1024,
        ];
    }

    private function validBatchPayload(): array
    {
        return [
            'upload_group_uuid' => '22222222-2222-2222-2222-222222222222',
            'model' => 'Vendor',
            'files' => [
                ['file_name' => 'a.png', 'file_type' => 'image/png', 'file_size' => 1024],
                ['file_name' => 'b.png', 'file_type' => 'image/png', 'file_size' => 2048],
            ],
        ];
    }

    public function test_vendor_with_permission_can_generate_single_presigned_url(): void
    {
        $vendor = $this->vendorAdmin(['vendor.uploads.generate']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->postJson('/api/vendor/v1/presigned-upload', $this->validSinglePayload());

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => ['upload_url', 's3_key', 'expires_at', 'file_name', 'file_type'],
        ]);
        self::assertStringStartsWith('http://127.0.0.1:1/cartjoin-test/', $response->json('data.upload_url'));
        self::assertStringContainsString('X-Amz-Signature=', $response->json('data.upload_url'));
    }

    public function test_vendor_with_permission_can_generate_batch_presigned_urls(): void
    {
        $vendor = $this->vendorAdmin(['vendor.uploads.generate']);

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->postJson('/api/vendor/v1/presigned-upload', $this->validBatchPayload());

        $response->assertOk();
        $response->assertJsonPath('data.count', 2);
        $response->assertJsonStructure(['data' => ['files', 'expires_at', 'count']]);
        $response->assertJsonCount(2, 'data.files');
        foreach ($response->json('data.files') as $file) {
            self::assertStringStartsWith('http://127.0.0.1:1/cartjoin-test/', $file['upload_url']);
            self::assertStringContainsString('X-Amz-Signature=', $file['upload_url']);
        }
    }

    public function test_vendor_without_permission_is_denied(): void
    {
        $vendor = $this->vendorAdmin([]); // no vendor.uploads.generate

        $response = $this->actingAs($vendor, 'vendor-api')
            ->withHeaders($this->approvedTenantHeader())
            ->postJson('/api/vendor/v1/presigned-upload', $this->validSinglePayload());

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/vendor/v1/presigned-upload', $this->validSinglePayload());

        $response->assertUnauthorized();
    }
}
