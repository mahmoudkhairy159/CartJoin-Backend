<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\CoreConfigValue;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;

final readonly class CustomerVerificationDelivery implements CustomerVerificationDeliveryInterface
{
    public function __construct(private SmsTransportInterface $sms, private CustomerVerificationEmailOutbox $email) {}

    public function available(string $destination): bool
    {
        if (filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            return $this->email->enabled();
        }

        // Provider access is pending. Never silently activate a live sender or a production test outbox.
        return app()->environment(['local', 'testing']) && $this->sms->isTest()
            && CoreConfigValue::bool('auth_user_sms_otp_enabled', (bool) config('user_auth.user.sms_otp_enabled', true));
    }

    public function send(string $destination, #[\SensitiveParameter] string $code): bool
    {
        if (! $this->available($destination)) {
            return false;
        }
        if (filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            return $this->email->send($destination, $code);
        }

        return $this->sms->send($destination, __('auth::customer.verification_subject'), __('auth::customer.test_only').' — '.__('auth::customer.verification_message', ['code' => $code]));
    }
}
