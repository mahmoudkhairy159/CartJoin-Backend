<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Review\App\Contracts\ReviewCustomerDispositionInterface;
use Modules\User\App\Contracts\CustomerAccountDispositionInterface;
use Modules\User\App\Contracts\CustomerAccountDispositionRepositoryInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Jobs\PurgeErasedCustomerPhoto;
use Modules\User\App\Models\User;

final readonly class CustomerAccountDispositionService implements CustomerAccountDispositionInterface
{
    public function __construct(
        private CustomerAccountDispositionRepositoryInterface $accounts,
        private CustomerDuplicateCaseRepositoryInterface $cases,
        private UserRepositoryInterface $users,
        private AuditLogServiceInterface $audit,
        private ReviewCustomerDispositionInterface $reviews,
    ) {}

    public function erase(int $userId, Model $actor): void
    {
        DB::transaction(function () use ($userId, $actor): void {
            $user = $this->accounts->customer($userId);
            if ($user->account_erased_at !== null) {
                return;
            }
            abort_unless($user->deleted_by_user_at !== null, 409);
            $this->checkObligations($userId);
            $this->reviews->erase($userId, $actor);
            $this->erasePersonalData($user, $actor);
        }, 3);
    }

    public function proveMerge(User $customer, int $caseId, int $survivingId, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($customer, $caseId, $survivingId, $password): void {
            $case = $this->accounts->duplicateCase($caseId);
            $participants = [(int) $case->first_customer_id, (int) $case->second_customer_id];
            $actorId = (int) $customer->id;
            abort_unless(in_array($actorId, $participants, true) && in_array($survivingId, $participants, true)
                && $participants[0] !== $participants[1] && ! in_array(0, $participants, true), 404);
            abort_if($case->resolved_at !== null, 409);
            $actor = $this->accounts->customer($actorId);
            abort_unless($actor->token_version === $customer->token_version && $this->canProve($actor, $password), 422);
            if ($case->proof_expires_at?->isFuture()) {
                abort_unless($case->surviving_customer_id === $survivingId, 409);
            } else {
                $case->forceFill([
                    'surviving_customer_id' => $survivingId,
                    'first_proof_version' => null,
                    'second_proof_version' => null,
                    'proof_expires_at' => now()->addMinutes(15),
                ]);
            }
            $case->forceFill([
                $actorId === $participants[0] ? 'first_proof_version' : 'second_proof_version' => $actor->token_version,
            ]);
            $this->accounts->saveCase($case);
            $this->audit->recordTransactional(null, 'customer_duplicate.proved', $case, [], $actor);
        }, 3);
    }

    public function merge(int $caseId, Model $actor): void
    {
        DB::transaction(function () use ($caseId, $actor): void {
            $case = $this->accounts->duplicateCase($caseId);
            if ($case->resolved_at !== null) {
                return;
            }
            $participants = [(int) $case->first_customer_id, (int) $case->second_customer_id];
            abort_unless($participants[0] !== $participants[1] && ! in_array(0, $participants, true)
                && in_array($case->surviving_customer_id, $participants, true)
                && $case->proof_expires_at?->isFuture(), 409);
            $first = $this->accounts->customer((int) $case->first_customer_id);
            $second = $this->accounts->customer((int) $case->second_customer_id);
            abort_unless($first->token_version === $case->first_proof_version
                && $second->token_version === $case->second_proof_version
                && $this->canParticipate($first) && $this->canParticipate($second), 409);
            $survivor = $case->surviving_customer_id === $first->id ? $first : $second;
            $source = $case->surviving_customer_id === $first->id ? $second : $first;
            $this->checkObligations((int) $source->id);
            $this->checkObligations((int) $survivor->id);
            $this->accounts->mergeRetainedRecords((int) $source->id, (int) $survivor->id);
            $this->reviews->merge((int) $source->id, (int) $survivor->id, $actor);
            $this->erasePersonalData($source, $actor);
            $this->users->saveSecurityChanges($survivor, ['token_version' => (int) $survivor->token_version + 1]);
            $case->forceFill(['resolved_at' => now(), 'proof_expires_at' => null]);
            $this->accounts->saveCase($case);
            $this->audit->recordTransactional(null, 'customer_duplicate.resolved', $case, [], $actor);
        }, 3);
    }

    private function checkObligations(int $userId): void
    {
        $inventory = $this->cases->inventory($userId);
        $obligations = $this->cases->unresolvedObligations($userId);
        abort_if(array_sum($obligations) > 0 || $inventory['wallet_balances'] > 0
            || $inventory['wallet_holds'] > 0 || $inventory['loyalty_balances'] > 0, 409);
    }

    private function canProve(User $user, #[\SensitiveParameter] string $password): bool
    {
        return $this->canParticipate($user) && filled($user->password) && Hash::check($password, $user->password);
    }

    private function canParticipate(User $user): bool
    {
        return $user->is_active && ! $user->blocked && ! $user->must_change_password
            && $user->deleted_by_user_at === null && $user->account_erased_at === null;
    }

    private function erasePersonalData(User $user, Model $actor): void
    {
        $photo = $user->image;
        $this->accounts->eraseProfile($user);
        $this->audit->recordTransactional(null, 'customer.account_erased', $user, [], $actor);
        if (is_string($photo) && $photo !== '') {
            PurgeErasedCustomerPhoto::dispatch((int) $user->id)->afterCommit();
        }
    }
}
