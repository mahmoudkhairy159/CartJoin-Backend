<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Imports\AdminsImport;
use Modules\Admin\App\Jobs\ImportAdminsJob;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Services\AdminService;
use Tests\TestCase;

/**
 * REQ-025-002 / US2 — ImportAdminsJob runs on the `imports` named queue.
 * REQ-025-003 / US4 — password-less import rows no longer receive the
 * hardcoded literal `Password1!`; each gets a distinct random password.
 *
 * Constitution Principle VII (Observability and Testability) plus the
 * named-queue convention in documentation/ai-context.md: bulk imports belong
 * on `imports`, never `default`; and security hardening — bulk-imported
 * accounts must not be left with a guessable credential.
 */
class AdminImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // import() stores the uploaded file on the `local` disk before
        // dispatching the job; ensure that disk exists for the test.
        Storage::fake('local');

        // The import's row validation requires a role to exist (role_id FK).
        Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);
    }

    /**
     * Triggering an admin import dispatches ImportAdminsJob onto the
     * `imports` queue, not the default queue (T007).
     */
    public function test_import_dispatches_job_onto_the_imports_queue(): void
    {
        Queue::fake();

        $service = $this->app->make(AdminService::class);
        $file = UploadedFile::fake()->create('admins.xlsx', 100, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $result = $service->import($file);

        $this->assertTrue($result['success']);
        Queue::assertPushed(ImportAdminsJob::class, 'imports');
        // Explicit negative: the job must NOT have landed on the default queue.
        Queue::assertNotPushed(ImportAdminsJob::class, 'default');
    }

    /**
     * Two password-less rows in one batch receive non-empty, non-equal,
     * non-`Password1!` password hashes (T011). Exercises the
     * ProcessesAdminImportRows row pipeline directly via AdminsImport so the
     * random-password fallback is observed without a real Excel file.
     */
    public function test_passwordless_rows_get_distinct_random_passwords(): void
    {
        $import = new AdminsImport(chunkSize: 500, override: true);

        $rows = new Collection([
            [
                'name' => 'Alpha Admin One',
                'username' => 'alpha_admin_one',
                'email' => 'alpha@example.test',
                'phone' => '+2000000101',
                'role_id' => (string) Role::first()->id,
                'is_active' => '1',
                'blocked' => '0',
                // password column intentionally absent -> fallback path
            ],
            [
                'name' => 'Beta Admin Two',
                'username' => 'beta_admin_two',
                'email' => 'beta@example.test',
                'phone' => '+2000000102',
                'role_id' => (string) Role::first()->id,
                'is_active' => '1',
                'blocked' => '0',
                // password column intentionally absent -> fallback path
            ],
        ]);

        // Run the shared row pipeline (createAdmin is reached because the
        // rows validate and no existing admin matches).
        $import->collection($rows);

        $alpha = Admin::where('email', 'alpha@example.test')->first();
        $beta = Admin::where('email', 'beta@example.test')->first();

        $this->assertNotNull($alpha, 'First password-less row should have been imported.');
        $this->assertNotNull($beta, 'Second password-less row should have been imported.');

        $alphaHash = DB::table('admins')->where('id', $alpha->id)->value('password');
        $betaHash = DB::table('admins')->where('id', $beta->id)->value('password');

        $this->assertNotEmpty($alphaHash, 'Password-less row must still receive a password.');
        $this->assertNotEmpty($betaHash, 'Password-less row must still receive a password.');

        // NOTE: asserting $alphaHash !== $betaHash would NOT prove the
        // underlying plaintexts differ — bcrypt (Admin's password mutator)
        // salts every call independently, so two hashes of the SAME literal
        // password are also guaranteed to differ. The only assertion that
        // actually distinguishes "random Str::password()" from "the old
        // hardcoded literal" is the Hash::check() against that literal below.

        // The previous hardcoded fallback was the literal 'Password1!'. Confirm
        // neither account verifies against it anymore.
        $this->assertFalse(
            Hash::check('Password1!', $alphaHash),
            'Imported admin must no longer verify against the old hardcoded fallback.'
        );
        $this->assertFalse(
            Hash::check('Password1!', $betaHash),
            'Imported admin must no longer verify against the old hardcoded fallback.'
        );
    }
}
