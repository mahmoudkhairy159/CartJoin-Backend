<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Services\SmsMisrOtpSender;
use App\Support\CoreConfigValue;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Modules\Auth\App\Contracts\User\CustomerVerificationDeliveryInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

final readonly class CustomerVerificationDelivery implements CustomerVerificationDeliveryInterface
{
    public function __construct(
        private SmsTransportInterface $sms,
        private CustomerVerificationEmailOutbox $email,
        private SmsMisrOtpSender $smsSender,
    ) {}

    public function availableChannels(): array
    {
        $channels = [];
        if ($this->emailAvailable()) {
            $channels[] = 'email';
        }
        if ($this->smsAvailable()) {
            $channels[] = 'sms';
        }

        return $channels;
    }

    public function available(string $destination): bool
    {
        return filter_var($destination, FILTER_VALIDATE_EMAIL) ? $this->emailAvailable() : $this->smsAvailable();
    }

    private function emailAvailable(): bool
    {
        return $this->email->enabled() || $this->liveMailer() !== null;
    }

    private function smsAvailable(): bool
    {
        return CoreConfigValue::bool('auth_user_sms_otp_enabled') && ($this->useSmsOutbox() || $this->useLiveSms());
    }

    public function send(string $destination, #[\SensitiveParameter] string $code): bool
    {
        if (! $this->available($destination)) {
            return false;
        }
        if (filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            if ($this->email->enabled()) {
                return $this->email->send($destination, $code);
            }
            $mailerName = $this->liveMailer();
            if ($mailerName === null) {
                return false;
            }
            $mailer = Mail::mailer($mailerName);

            return $mailer->getSymfonyTransport() instanceof SmtpTransport && $mailer->raw(
                __('auth::customer.verification_message', ['code' => $code]),
                fn (Message $message) => $message->to($destination)->subject(__('auth::customer.verification_subject')),
            ) !== null;
        }

        if ($this->useSmsOutbox()) {
            return $this->sms->send($destination, __('auth::customer.verification_subject'), __('auth::customer.test_only').' — '.__('auth::customer.verification_message', ['code' => $code]));
        }

        return $this->smsSender->send($destination, $code);
    }

    private function liveMailer(): ?string
    {
        $mailer = config('auth.customer_verification_smtp_mailer');

        return ! app()->environment(['local', 'testing']) && is_string($mailer)
            && config('mail.mailers.'.$mailer.'.transport') === 'smtp' ? $mailer : null;
    }

    private function useSmsOutbox(): bool
    {
        return app()->environment(['local', 'testing']) && $this->sms->isTest();
    }

    private function useLiveSms(): bool
    {
        return ! app()->environment(['local', 'testing']) && (bool) config('auth.customer_verification_live_sms', false)
            && config('smsmisr.base_url') && config('smsmisr.username') && config('smsmisr.password')
            && config('smsmisr.sender') && config('smsmisr.otp_template');
    }
}
