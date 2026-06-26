<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\PhoneNormalizer;
use Exception;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\App\Contracts\User\PasswordResetServiceInterface;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Traits\OtpTrait;
use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;

class PasswordResetService implements PasswordResetServiceInterface
{
    use OtpTrait;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly OtpServiceInterface $otpService
    ) {}

    /** @throws Exception */
    public function sendForgotPasswordOtp(string $identity): bool
    {
        [$user, $isEmail, $normalizedPhone] = $this->resolveUserByIdentity($identity);

        if (! $user) {
            throw new Exception(__('auth::app.user.resetPassword.not_found'), 404);
        }

        $sent = $this->sendPurposeOtp(
            $user,
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        if (! $sent) {
            throw new Exception(__('auth::app.user.otp.cant_send'), 400);
        }

        return true;
    }

    /** @throws Exception */
    public function resendOtp(string $identity): bool
    {
        [$user, $isEmail, $normalizedPhone] = $this->resolveUserByIdentity($identity);

        if (! $user) {
            throw new Exception(__('auth::app.user.resetPassword.not_found'), 404);
        }

        $resent = $this->resendPurposeOtp(
            $user,
            OtpPurpose::PasswordReset->value,
            $isEmail ? null : $normalizedPhone
        );

        if (! $resent) {
            throw new Exception(__('auth::app.user.otp.cant_send'), 400);
        }

        return true;
    }

    public function resetPassword(ResetPasswordRequest $request): array
    {
        try {
            $otpCode         = $request->code;
            $identity        = trim((string) $request->identity);
            $isEmail         = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

            if (! $user) {
                return ['success' => false, 'data' => [], 'message' => __('auth::app.user.resetPassword.not_found'), 'status' => 404];
            }

            $isValidOtp = $this->otpService->verifyOtp(
                $user->id,
                $otpCode,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isValidOtp) {
                return ['success' => false, 'data' => [], 'message' => __('auth::app.user.verification.invalid_otp'), 'status' => 400];
            }

            $updated = $this->userRepository->updatePassword($user, $request->password);

            if ($updated) {
                $this->otpService->deleteAllByUserId($user->id);

                return ['success' => true, 'data' => [], 'message' => __('auth::app.user.resetPassword.reset-successfully'), 'status' => 200];
            }

            return ['success' => false, 'data' => [], 'message' => __('auth::app.user.resetPassword.reset-failed'), 'status' => 400];
        } catch (Exception $e) {
            return ['success' => false, 'data' => [$e->getMessage()], 'message' => __('basemodule::app.something-went-wrong'), 'status' => 500];
        }
    }

    public function verifyOtp(array $data): array
    {
        try {
            $identity        = trim((string) ($data['identity'] ?? $data['phone'] ?? ''));
            $isEmail         = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

            if (! $user) {
                return ['success' => false, 'data' => [], 'message' => __('auth::app.user.resetPassword.not_found'), 'status' => 404];
            }

            $isValid = $this->otpService->checkOtp(
                $user->id,
                (string) $data['code'],
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isValid) {
                return ['success' => false, 'data' => [], 'message' => __('auth::app.user.otp.invalid_otp'), 'status' => 400];
            }

            return ['success' => true, 'data' => [], 'message' => __('auth::app.user.otp.valid_otp'), 'status' => 200];
        } catch (Exception $e) {
            return ['success' => false, 'data' => [$e->getMessage()], 'message' => __('basemodule::app.something-went-wrong'), 'status' => 500];
        }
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
        $isEmail         = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $user = $isEmail
            ? $this->userRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);

        return [$user, $isEmail, $normalizedPhone];
    }
}
