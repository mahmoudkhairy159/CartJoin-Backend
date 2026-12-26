<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Tenant;

use Exception;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\LoginStateRepositoryInterface;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface;
use Modules\Auth\App\Traits\ResolvesTenantAuthContext;
use Modules\Auth\App\Traits\TenantAdminOtpTrait;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantOtpRepositoryInterface;
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;

class PasswordResetService implements PasswordResetServiceInterface
{
    use ResolvesTenantAuthContext;
    use TenantAdminOtpTrait;

    public function __construct(
        private readonly TenantOtpRepositoryInterface $tenantOtpRepository,
        private readonly TenantAdminRepositoryInterface $tenantAdminRepository,
        private readonly LoginStateRepositoryInterface $loginState,
    ) {}

    /**
     * Generate and email an OTP to the given tenant admin address.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops
     * (returns true without sending) so the caller can return the same
     * "if this account exists..." response for known and unknown identities.
     *
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $email): bool
    {
        // TENANCY-001 — scope to the resolved tenant workspace; see AuthService::login().
        $admin = $this->tenantAdminRepository->findByEmailAndTenant($email, (int) $this->resolveTenantAuthContext()->getKey());

        if (! $admin?->canAccessWorkspace()) {
            return true;
        }

        $this->checkAndSendOtpCode($admin);

        return true;
    }

    /**
     * Resend a fresh OTP (only when the previous one has expired).
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops.
     *
     * @throws Exception
     */
    public function resendOtpCode(string $email): bool
    {
        // TENANCY-001 — scope to the resolved tenant workspace; see AuthService::login().
        $admin = $this->tenantAdminRepository->findByEmailAndTenant($email, (int) $this->resolveTenantAuthContext()->getKey());

        if (! $admin?->canAccessWorkspace()) {
            return true;
        }

        // SEC-005 — a still-active OTP silently no-ops (same observable
        // result as an unknown identity) instead of throwing a distinct 400
        // that would let a caller confirm the account exists.
        $this->resendResetOtp($admin);

        return true;
    }

    /**
     * Verify the OTP and set the new password.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     * REQ-026-005 — the password write now goes through the Tenant Admin
     * repository's `updatePassword()` instead of `forceFill()->save()` on the
     * model, restoring the mandatory Controller→Service→Repository flow.
     *
     * @throws Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $tenant = $this->resolveTenantAuthContext();

        return DB::transaction(function () use ($tenant, $email, $password, $otpCode): bool {
            app(TenantStaffPolicy::class)->lockTenants((int) $tenant->id);
            if (! $this->loginState->activeTenant((int) $tenant->id)) {
                return false;
            }
            $admin = $this->tenantAdminRepository->findByEmailAndTenant($email, (int) $tenant->id);

            if (! $admin?->canAccessWorkspace() || ! $this->isValidOtpCode($admin, $otpCode)) {
                return false;
            }

            if (! $this->tenantAdminRepository->updatePassword($admin, $password)) {
                throw new Exception(__('auth::app.tenant.resetPassword.reset-failed'), 400);
            }
            $this->deleteAllOtps($admin->id);
            app(AuditLogServiceInterface::class)->recordTransactional((int) $tenant->id, 'tenant_staff_password_recovered', $admin, [], $admin);

            return true;
        }) ?: throw new Exception(__('auth::app.tenant.otp.invalid_otp'), 400);
    }

    /**
     * Verify the OTP without consuming it (used for a two-step reset flow).
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     *
     * @throws Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        // TENANCY-001 — scope to the resolved tenant workspace; see AuthService::login().
        $admin = $this->tenantAdminRepository->findByEmailAndTenant($email, (int) $this->resolveTenantAuthContext()->getKey());

        if (! $admin?->canAccessWorkspace() || ! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.tenant.otp.invalid_otp'), 400);
        }

        return true;
    }

    public function checkOtpCodeExpiration(int $tenantAdminId): bool
    {
        return $this->checkOtpCodeExpirationByTenantAdminId($tenantAdminId);
    }
}
