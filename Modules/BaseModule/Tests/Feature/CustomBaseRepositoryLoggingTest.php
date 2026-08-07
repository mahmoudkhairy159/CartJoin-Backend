<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Tests\TestCase;

/**
 * REQ-055-001 — observable failure logging in the shared repository.
 *
 * `CustomBaseRepository::createOne()`/`updateOne()`/`deleteOne()` previously
 * caught `\Throwable`, rolled back, and returned `false` with the exception
 * discarded entirely — no `report()`/`Log` call anywhere in the catch block.
 * Since nearly every module's CRUD flows through this shared base, every
 * currently-swallowed failure was invisible to every log/monitoring channel.
 *
 * This is BaseModule's first real feature test. It builds a throwaway
 * concrete repository + model bound to an ad-hoc `base_module_test_records`
 * table, forces a real DB-level failure on each CRUD path, and asserts two
 * things per path:
 *   1. The `false`-return contract is unchanged (REQ-055-002).
 *   2. The caught `\Throwable` is now reported via Laravel's log channel.
 *
 * RefreshDatabase is intentionally NOT used: the suite only needs this
 * ad-hoc table, and full-graph migrations currently fail on SQLite when
 * dropping foreign keys by name.
 */
class CustomBaseRepositoryLoggingTest extends TestCase
{
    private const TABLE = 'base_module_test_records';

    /**
     * A concrete subclass of the abstract repository, bound to the ad-hoc
     * test model. Anonymous so the test is fully self-contained.
     */
    private function makeRepository(): CustomBaseRepository
    {
        return new class($this->app) extends CustomBaseRepository
        {
            public function model(): string
            {
                return BaseModuleTestRecord::class;
            }

            // No file fields — keeps the test free of request/upload concerns.
            protected function fileFields(): array
            {
                return [];
            }
        };
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);

        // Ad-hoc table with a UNIQUE constraint so a duplicate insert triggers
        // a real QueryException inside createOne()'s try block.
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('label')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);

        parent::tearDown();
    }

    public function test_createone_logs_the_underlying_exception_on_failure(): void
    {
        Log::spy();

        $repo = $this->makeRepository();

        // First insert succeeds.
        $repo->createOne(['code' => 'A']);

        // Second insert with the same unique code fails inside the try block.
        $result = $repo->createOne(['code' => 'A']);

        // Contract unchanged (REQ-055-002): failure still returns false.
        $this->assertFalse($result, 'createOne() must still return false on failure');

        // NEW behaviour (REQ-055-001): the underlying QueryException was reported.
        Log::shouldHaveReceived('error')
            ->withArgs(function ($message): bool {
                return str_contains((string) $message, 'Integrity constraint violation')
                    || str_contains((string) $message, 'UNIQUE constraint failed');
            })
            ->atLeast()
            ->once();
    }

    public function test_updateone_logs_the_underlying_exception_on_failure(): void
    {
        Log::spy();

        $repo = $this->makeRepository();
        $existingId = DB::table(self::TABLE)->insertGetId([
            'code' => 'A',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table(self::TABLE)->insert([
            'code' => 'B',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Updating A's unique code to B collides → failure inside the try block.
        $result = $repo->updateOne(['code' => 'B'], $existingId);

        $this->assertFalse($result, 'updateOne() must still return false on failure');

        Log::shouldHaveReceived('error')
            ->atLeast()
            ->once();
    }

    public function test_deleteone_logs_the_underlying_exception_on_failure(): void
    {
        Log::spy();

        $repo = $this->makeRepository();
        $id = DB::table(self::TABLE)->insertGetId([
            'code' => 'DEL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // ModelNotFoundException is in Laravel's internalDontReport list, so
        // report(findOrFail-miss) would not hit Log::error. Force a reportable
        // QueryException instead by removing the table under the repository.
        Schema::drop(self::TABLE);

        $result = $repo->deleteOne($id);

        $this->assertFalse($result, 'deleteOne() must still return false on failure');

        Log::shouldHaveReceived('error')
            ->atLeast()
            ->once();
    }

    public function test_successful_operations_do_not_log_errors(): void
    {
        // Belt-and-braces: the report() call must only fire on the catch path,
        // never on success — otherwise every CRUD op across the platform would
        // spam the log.
        Log::spy();

        $repo = $this->makeRepository();

        $created = $repo->createOne(['code' => 'OK']);
        $this->assertNotFalse($created, 'sanity: createOne() succeeded');

        Log::shouldNotHaveReceived('error');
    }
}
