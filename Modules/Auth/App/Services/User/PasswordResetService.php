<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\CoreConfigValue;
use App\Support\PhoneNormalizer;
use Exception;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;
use Modules\Auth\App\Traits\OtpTrait;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;

class PasswordResetService implements PasswordResetServiceInterface
{
    use OtpTrait;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly OtpServiceInterface $otpService
    ) {}

    /**
     * Generate and send an OTP for password reset.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops
     * (returns true without sending) so the caller can return the same
     * "if this account exists..." response for known and unknown identities.
     *
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $identity): bool
    {
        [$user, $isEmail, $normalizedPhone] = $this->resolveUserByIdentity($identity);

        if (! $user || (! $isEmail && ! CoreConfigValue::bool(
            'auth_user_sms_otp_enabled',
            (bool) config('user_auth.user.sms_otp_enabled', true)
        ))) {
            return true;
        }

        // SEC-005 — a still-active OTP silently no-ops (same observable
        // result as an unknown identity) instead of throwing a distinct 400
        // that would let a caller confirm the account exists.
        $this->sendPurposeOtp(
            $user,
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        return true;
    }

    /**
     * Resend the password-reset OTP.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops.
     *
     * @throws Exception
     */
    public function resendOtp(string $identity): bool
    {
        [$user, $isEmail, $normalizedPhone] = $this->resolveUserByIdentity($identity);

        if (! $user || (! $isEmail && ! CoreConfigValue::bool(
            'auth_user_sms_otp_enabled',
            (bool) config('user_auth.user.sms_otp_enabled', true)
        ))) {
            return true;
        }

        // SEC-005 — see sendForgotPasswordOtp().
        $this->resendPurposeOtp(
            $user,
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        return true;
    }

    /**
     * Verify the OTP and update the password.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     *
     * @throws Exception
     */
    public function resetPassword(ResetPasswordRequest $request): bool
    {
        $otpCode = $request->code;
        $identity = trim((string) $request->identity);
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $user = $isEmail
            ? $this->userRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

        if (! $user) {
            throw new Exception(__('auth::app.user.verification.invalid_otp'), 400);
        }

        $isValidOtp = $this->otpService->verifyOtp(
            $user->id,
            $otpCode,
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        if (! $isValidOtp) {
            throw new Exception(__('auth::app.user.verification.invalid_otp'), 400);
        }

        $updated = $this->userRepository->updatePassword($user, $request->password);

        if (! $updated) {
            throw new Exception(__('auth::app.user.resetPassword.reset-failed'), 400);
        }

        $this->otpService->deleteAllByUserId($user->id);

        return true;
    }

    /**
     * Check the OTP without consuming it (used before the reset step).
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     *
     * @throws Exception
     */
    public function verifyOtp(array $data): bool
    {
        $identity = trim((string) ($data['identity'] ?? $data['phone'] ?? ''));
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $user = $isEmail
            ? $this->userRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

        if (! $user) {
            throw new Exception(__('auth::app.user.otp.invalid_otp'), 400);
        }

        $isValid = $this->otpService->checkOtp(
            $user->id,
            (string) $data['code'],
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        if (! $isValid) {
            throw new Exception(__('auth::app.user.otp.invalid_otp'), 400);
        }

        return true;
    }

    /** @throws Exception */
    public function changePassword(User $user, string $oldPassword, string $newPassword): bool
    {
        if (! Hash::check($oldPassword, $user->password)) {
            throw new Exception(__('auth::app.user.password.invalid_old_password'), 422);
        }

        return (bool) $this->userRepository->updatePassword($user, $newPassword);
    }

    /** @return array{User|null, bool, string|null} */
    private function resolveUserByIdentity(string $identity): array
    {
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $user = $isEmail
            ? $this->userRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

        return [$user, $isEmail, $normalizedPhone];
    }
}
