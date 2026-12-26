<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\Models\UploadSession;
use Tests\TestCase;

/**
 * REQ-022-005 / US2 — Authorization gaps on presigned-upload generation.
 *
 * Constitution Principle IV (Layered Guards and RBAC): every endpoint that
 * mints a real resource (a presigned S3 PUT URL) must carry a guard AND an
 * explicit permission check; the user-api guest bypass is removed.
 *
 * Asserts: 403 for an admin lacking `uploads.generate`; 200 for an admin
 * granted it; 401 for an unauthenticated user-api caller. The permission
 * middleware returns HTTP 401 with `statusCode: 403` in the body — both are
 * asserted so the contract is pinned even if the status code is normalized
 * later.
 *
 * NOTE: these tests use RefreshDatabase. The repo's full cross-module
 * migration graph currently needs `php artisan module:migrate-fresh-ordered`
 * (not plain `migrate`) to order cross-module foreign keys, so a clean run
 * requires that ordering in the test bootstrap. The auth assertions above
 * short-circuit before the upload service is reached where possible.
 */
class PresignedUploadAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(): array
    {
        return [
            'upload_group_uuid' => '11111111-1111-1111-1111-111111111111',
            'model' => 'CoreConfig',
            'file_name' => 'logo.png',
            'file_type' => 'image/png',
            // Required alongside a single file.
            'file_size' => 1024,
        ];
    }

    private function adminWithPermission(bool $granted): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? ['uploads.generate'] : [],
        ]);

        return Admin::create([
            'name' => $granted ? 'Granted Admin' : 'Denied Admin',
            'username' => $granted ? 'granted_admin' : 'denied_admin',
            'email' => ($granted ? 'granted' : 'denied').'@example.test',
            'phone' => $granted ? '2000000001' : '2000000002',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_admin_without_uploads_generate_permission_is_denied(): void
    {
        $admin = $this->adminWithPermission(granted: false);

        $response = $this->actingAs($admin, 'admin-api')
            ->postJson('/api/admin/v1/presigned-upload', $this->validPayload());

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_admin_with_uploads_generate_permission_is_allowed(): void
    {
        $admin = $this->adminWithPermission(granted: true);

        $response = $this->actingAs($admin, 'admin-api')
            ->postJson('/api/admin/v1/presigned-upload', $this->validPayload());

        $response->assertOk();
        $response->assertJsonStructure(['data' => ['upload_url', 's3_key', 'expires_at', 'file_name', 'file_type']]);
        self::assertStringStartsWith('http://127.0.0.1:1/cartjoin-test/', $response->json('data.upload_url'));
        self::assertStringContainsString('X-Amz-Signature=', $response->json('data.upload_url'));
    }

    public function test_user_api_presigned_upload_requires_authentication(): void
    {
        // Guest bypass removed (REQ-022-005) — no Authorization header.
        $response = $this->postJson('/api/user/v1/presigned-upload', $this->validPayload());

        $response->assertUnauthorized();
    }

    public function test_upload_url_requires_a_persisted_session(): void
    {
        UploadSession::creating(static fn () => false);
        $this->actingAs($this->adminWithPermission(granted: true), 'admin-api')
            ->postJson('/api/admin/v1/presigned-upload', $this->validPayload())
            ->assertServerError()->assertJsonMissingPath('data.upload_url');
    }

    public function test_a_failed_batch_does_not_leave_orphaned_sessions(): void
    {
        $this->actingAs($this->adminWithPermission(granted: true), 'admin-api');
        UploadSession::creating(static fn (UploadSession $session): bool => $session->file_name !== 'second.png');
        try {
            app(PresignedUploadServiceInterface::class)->generateBatch([
                ['file_name' => 'first.png', 'file_type' => 'image/png', 'file_size' => 512],
                ['file_name' => 'second.png', 'file_type' => 'image/png', 'file_size' => 512],
            ], null, 'CoreConfig');
            self::fail('A rejected upload session must fail the batch.');
        } catch (\RuntimeException $e) {
            self::assertSame('Unable to open the upload session.', $e->getMessage());
        }

        self::assertSame(0, UploadSession::query()->count());
    }
}
