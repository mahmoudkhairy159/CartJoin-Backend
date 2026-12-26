<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\StorefrontTenantResolver;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\User;

class PasswordResetService implements PasswordResetServiceInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly GlobalCustomerRecoveryServiceInterface $recovery,
        private readonly StorefrontTenantResolver $tenantResolver,
    ) {}

    public function sendForgotPasswordOtp(string $identity): bool
    {
        if ($this->hasStorefront()) {
            $this->recovery->requestRecovery($identity, (string) request()->ip(), app()->getLocale());
        }

        return true;
    }

    public function resendOtp(string $identity): bool
    {
        return $this->sendForgotPasswordOtp($identity);
    }

    public function resetPassword(ResetPasswordRequest $request): bool
    {
        if (! $this->hasStorefront()) {
            throw $this->invalidProof();
        }

        try {
            $this->recovery->reset($request->validated());
        } catch (ValidationException) {
            throw $this->invalidProof();
        }

        return true;
    }

    public function verifyOtp(#[\SensitiveParameter] array $data): bool
    {
        if (! $this->hasStorefront() || ! $this->recovery->verifyRecovery((string) ($data['identity'] ?? $data['phone'] ?? ''), (string) $data['code'])) {
            throw $this->invalidProof();
        }

        return true;
    }

    public function changePassword(User $user, #[\SensitiveParameter] string $oldPassword, #[\SensitiveParameter] string $newPassword): bool
    {
        return DB::transaction(function () use ($user, $oldPassword, $newPassword): bool {
            $locked = $this->userRepository->lockCentralCustomer((int) $user->id);
            if (! $locked || $locked->token_version !== $user->token_version || ! Hash::check($oldPassword, $locked->password)) {
                throw new Exception(__('auth::app.user.password.invalid_old_password'), 422);
            }
            if (! $this->userRepository->updatePassword($locked, $newPassword)) {
                throw new \RuntimeException('Customer password update failed.');
            }
            $locked->fcmTokens()->delete();
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.password_changed', $locked, [], $locked);

            return true;
        }, 3);
    }

    private function hasStorefront(): bool
    {
        try {
            $this->tenantResolver->resolveTenant(request());

            return true;
        } catch (TenantNotResolvable) {
            return false;
        }
    }

    private function invalidProof(): Exception
    {
        return new Exception(__('auth::app.user.verification.invalid_otp'), 400);
    }
}
