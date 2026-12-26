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
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelManager;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Imports\AdminsImport;
use Modules\Admin\App\Jobs\ImportAdminsJob;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Admin\App\Services\AdminService;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use RuntimeException;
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

    public function test_phone_only_import_does_not_reserve_an_empty_email_identity(): void
    {
        $import = new AdminsImport(chunkSize: 500, override: true);
        $import->collection(new Collection([[
            'name' => 'Phone Only Admin', 'username' => 'phone_only_admin', 'email' => '',
            'phone' => '01012345678', 'role_id' => (string) Role::first()->id,
            'is_active' => '1', 'blocked' => '0',
        ]]));
        $this->assertSame(0, $import->getStats()['failed']);
        $this->assertDatabaseHas('admins', ['username' => 'phone_only_admin', 'phone' => '201012345678', 'email' => null]);
    }

    public function test_preview_enqueue_failure_is_traceable_and_cleans_up_the_workbook(): void
    {
        $this->mock(PlatformSpreadsheetJobRepositoryInterface::class)
            ->shouldReceive('enqueue')->once()->andThrow(new RuntimeException('private queue details'));
        $file = UploadedFile::fake()->create('sample.xlsx', 100);
        $result = $this->app->make(AdminService::class)->validateImport($file);

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['error_reference']);
        $this->assertArrayNotHasKey('errors', $result);
        $this->assertStringNotContainsString('private queue details', json_encode($result, JSON_THROW_ON_ERROR));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    protected function setUp(): void
    {
        parent::setUp();

        // import() stores the uploaded file on the `local` disk before
        // dispatching the job; ensure that disk exists for the test.
        Storage::fake('local');

        // The import's row validation requires a role to exist (role_id FK).
        Role::create([
            'permission_type' => 'all',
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
        // `assertPushed`'s second argument is a *callback*, not a queue name —
        // passing the string made PHP look for a function called `imports()`.
        Queue::assertPushedOn('imports', ImportAdminsJob::class);
        // Explicit negative: the job must NOT have landed on the default queue.
        Queue::assertNotPushed(
            ImportAdminsJob::class,
            fn (ImportAdminsJob $job): bool => $job->queue === 'default',
        );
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

    /**
     * BUG-001 regression: the inner AdminsImport must NOT be a queued chunk
     * chain. When ImportAdminsJob::handle() runs Excel::import(), the chunk
     * chain must execute inline within that single worker job so getStats(),
     * the success log, and file cleanup all describe the actual rows — instead
     * of returning default zero stats while real work continues in a detached
     * queue (the previous behavior, which left operators with a false
     * completion signal and an untracked chain not pinned to `imports`).
     *
     * Acceptance: "Completion is not recorded until every chunk finishes" and
     * "Final counts aggregate all chunks and failures" (BUG-001).
     *
     * We build a real .xlsx, run the job's handle() directly (synchronous, no
     * worker), and assert the rows actually landed in the DB. Under the old
     * ShouldQueue+WithChunkReading inner import, Excel::import() returned a
     * PendingDispatch and zero rows would exist here.
     */
    public function test_import_job_runs_chunks_inline_and_aggregates_real_rows(): void
    {
        $roleId = Role::first()->id;

        // Two valid rows + one row with an invalid phone (fails validation),
        // so we can prove both success and failure aggregation happen inline.
        $rows = collect([
            [
                'name' => 'Inline Admin One',
                'username' => 'inline_admin_one',
                'email' => 'inline1@example.test',
                'phone' => '+2000000201',
                'role_id' => (string) $roleId,
                'is_active' => '1',
                'blocked' => '0',
                'password' => 'Sup3rSecret!',
            ],
            [
                'name' => 'Inline Admin Two',
                'username' => 'inline_admin_two',
                'email' => 'inline2@example.test',
                'phone' => '+2000000202',
                'role_id' => (string) $roleId,
                'is_active' => '1',
                'blocked' => '0',
                'password' => 'Sup3rSecret!',
            ],
            [
                'name' => 'Bad Phone Admin',
                'username' => 'bad_phone_admin',
                'email' => 'badphone@example.test',
                'phone' => 'not-a-phone', // violates /^\+\d{10,15}$/
                'role_id' => (string) $roleId,
                'is_active' => '1',
                'blocked' => '0',
                'password' => 'Sup3rSecret!',
            ],
        ]);

        // Write a real .xlsx the job can read back through Excel::import().
        // `FromCollection` alone writes the values and no header row, so
        // `AdminsImport`'s `WithHeadingRow` took the first *data* row as the
        // headings and keyed every later row by its values. The fixture has to
        // carry the headings the real template does.
        $export = new class($rows) implements FromCollection, WithHeadings
        {
            public function __construct(private readonly Collection $rows) {}

            public function collection(): Collection
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return array_keys($this->rows->first());
            }
        };

        $filePath = 'admin_imports/bug001_regression_'.now()->format('Ymd_His').'.xlsx';
        Excel::store($export, $filePath, 'local', ExcelManager::XLSX);

        $job = new ImportAdminsJob(
            filePath: $filePath,
            chunkSize: 500,
            jobId: 'bug-001-regression',
            override: true,
        );

        // Run the job synchronously — this is where the bug used to manifest:
        // handle() would have logged success with zero stats and deleted the
        // file before any chunk ran. With the fix, the whole chain runs here.
        $job->handle();

        // The two valid rows must have actually been persisted. Under the old
        // detached-chain behavior this count would be 0.
        $this->assertSame(
            2,
            Admin::whereIn('email', ['inline1@example.test', 'inline2@example.test'])->count(),
            'ImportAdminsJob must process rows inline — valid rows should exist immediately after handle() returns.'
        );

        // The invalid row must NOT have been persisted.
        $this->assertNull(
            Admin::where('email', 'badphone@example.test')->first(),
            'Row failing validation must not be persisted.'
        );

        // Cleanup must have run at the true terminal point (after the chain),
        // proving the job's lifecycle is bound to the actual work.
        $this->assertFalse(
            Storage::disk('local')->exists($filePath),
            'Import file must be cleaned up after the inline chunk chain completes.'
        );
    }

    /**
     * SEC-005 — weak passwords rejected by StoreAdminRequest must also fail import.
     */
    public function test_import_rejects_weak_supplied_password(): void
    {
        $import = new AdminsImport(chunkSize: 500, override: true);

        $rows = new Collection([
            [
                'name' => 'Weak Password Admin',
                'username' => 'weak_password_admin',
                'email' => 'weakpass@example.test',
                'phone' => '+2000000301',
                'role_id' => (string) Role::first()->id,
                'is_active' => '1',
                'blocked' => '0',
                'password' => 'aaaaaaaa',
            ],
        ]);

        $import->collection($rows);

        $this->assertNull(Admin::where('email', 'weakpass@example.test')->first());
        $this->assertSame(1, $import->getStats()['failed']);
    }

    /**
     * SEC-004 — validation/error diagnostics must never retain plaintext passwords.
     */
    public function test_import_error_stats_redact_passwords(): void
    {
        $import = new AdminsImport(chunkSize: 500, override: true);

        $rows = new Collection([
            [
                'name' => 'Bad Phone Secret',
                'username' => 'bad_phone_secret',
                'email' => 'badphonesecret@example.test',
                'phone' => 'not-a-phone',
                'role_id' => (string) Role::first()->id,
                'is_active' => '1',
                'blocked' => '0',
                'password' => 'Sup3rSecret!99',
            ],
        ]);

        $import->collection($rows);

        $stats = $import->getStats();
        $this->assertSame(1, $stats['failed']);
        $this->assertSame('[REDACTED]', $stats['errors'][0]['data']['password'] ?? null);
        $encoded = json_encode($stats);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('Sup3rSecret!99', $encoded);
    }
}
