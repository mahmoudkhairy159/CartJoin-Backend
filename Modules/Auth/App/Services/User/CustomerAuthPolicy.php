<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\CoreConfigValue;
use Modules\Auth\App\Contracts\CustomerAuthPolicyInterface;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;

final readonly class CustomerAuthPolicy implements CustomerAuthPolicyInterface
{
    public function __construct(private CustomerVerificationDeliveryInterface $delivery) {}

    public function allowsIdentity(bool $isPhone): bool
    {
        return match ($this->loginMode()) {
            'phone' => $isPhone,
            'email_or_username' => ! $isPhone,
            default => true,
        };
    }

    public function capabilities(): array
    {
        $loginMode = $this->loginMode();
        $channels = $this->delivery->availableChannels();

        return [
            'login_mode' => $loginMode,
            'recovery_channels' => $channels,
            'phone_registration_available' => $loginMode !== 'email_or_username' && in_array('sms', $channels, true),
            'recovery_resend_after_seconds' => CustomerRegistrationService::CHALLENGE_RESEND_SECONDS,
        ];
    }

    private function loginMode(): string
    {
        if (! CoreConfigValue::bool('auth_user_phone_login_enabled')) {
            return 'email_or_username';
        }

        return CoreConfigValue::bool('auth_user_dual_login_enabled') ? 'email_or_username_or_phone' : 'phone';
    }
}
