<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\User\App\Contracts\CustomerAccountDispositionInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseRepositoryInterface;
use Modules\User\App\Models\CustomerDuplicateCase;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CustomerDispositionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $first;

    private User $second;

    private CustomerAccountDispositionInterface $disposition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = User::factory()->create(['tenant_id' => null, 'password' => 'FirstAccount!12'])->refresh();
        $this->second = User::factory()->create(['tenant_id' => null, 'password' => 'SecondAccount!12'])->refresh();
        $this->disposition = app(CustomerAccountDispositionInterface::class);
    }

    public function test_rejected_case_creation_cannot_return_a_phantom_case(): void
    {
        $this->veto(CustomerDuplicateCase::class, 'creating', fn () => $this->openCase());
        self::assertDatabaseCount('customer_duplicate_cases', 0);
    }

    public function test_rejected_proof_neither_selects_a_survivor_nor_starts_the_confirmation_window(): void
    {
        $case = $this->openCase();
        $this->veto(CustomerDuplicateCase::class, 'updating', fn () => $this->disposition->proveMerge($this->first, $case->id, $this->first->id, 'FirstAccount!12'));
        self::assertNull($case->fresh()->surviving_customer_id);
        self::assertNull($case->fresh()->proof_expires_at);
        self::assertNull($case->fresh()->first_proof_version);
    }

    public function test_rejected_resolution_rolls_back_both_accounts_and_keeps_the_proofs_for_retry(): void
    {
        $case = $this->confirmedCase();
        $actor = Admin::factory()->create();
        $this->veto(CustomerDuplicateCase::class, 'updating', fn () => $this->disposition->merge($case->id, $actor));
        self::assertNull($case->fresh()->resolved_at);
        self::assertTrue($case->fresh()->proof_expires_at->isFuture());
        self::assertSame($this->first->token_version, $this->first->fresh()->token_version);
        self::assertSame($this->second->email, $this->second->fresh()->email);
        self::assertNull($this->second->fresh()->account_erased_at);

        $this->disposition->merge($case->id, $actor);
        $this->disposition->merge($case->id, $actor);
        self::assertNotNull($case->fresh()->resolved_at);
        self::assertSame($this->first->token_version + 1, $this->first->fresh()->token_version);
        self::assertNotNull($this->second->fresh()->account_erased_at);
    }

    public function test_rejected_personal_data_erasure_rolls_back_customer_references(): void
    {
        $case = $this->confirmedCase();
        $actor = Admin::factory()->create();
        $this->veto(User::class, 'updating', fn () => $this->disposition->merge($case->id, $actor));
        self::assertNull($case->fresh()->resolved_at);
        self::assertSame($this->first->token_version, $this->first->fresh()->token_version);
        self::assertSame($this->second->email, $this->second->fresh()->email);
        self::assertNull($this->second->fresh()->account_erased_at);
    }

    public function test_stale_survivor_outside_the_proven_pair_cannot_trigger_a_merge(): void
    {
        $case = $this->confirmedCase();
        $other = User::factory()->create(['tenant_id' => null]);
        $case->forceFill(['surviving_customer_id' => $other->id])->save();
        try {
            $this->disposition->merge($case->id, Admin::factory()->create());
            self::fail('A stale survivor must be rejected.');
        } catch (HttpException $error) {
            self::assertSame(409, $error->getStatusCode());
        }
        self::assertNull($case->fresh()->resolved_at);
        self::assertNull($this->first->fresh()->account_erased_at);
        self::assertNull($this->second->fresh()->account_erased_at);
    }

    private function confirmedCase(): CustomerDuplicateCase
    {
        $case = $this->openCase();
        $this->disposition->proveMerge($this->first, $case->id, $this->first->id, 'FirstAccount!12');
        $this->disposition->proveMerge($this->second, $case->id, $this->first->id, 'SecondAccount!12');

        return $case->refresh();
    }

    private function openCase(): CustomerDuplicateCase
    {
        return app(CustomerDuplicateCaseRepositoryInterface::class)->openCase($this->first->id, $this->second->id);
    }

    private function veto(string $model, string $event, callable $operation): void
    {
        $events = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $events);
        try {
            $model::$event(static fn () => false);
            $operation();
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());

            return;
        } finally {
            $model::setEventDispatcher($events);
        }
        self::fail('A rejected write was accepted.');
    }
}
