<?php

namespace Modules\Auth\App\Emails;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    protected string $otpCode;
    protected int $minutes;
    protected string $logoUrl;
    protected string $websiteName;

    public function __construct(string $otpCode, int $minutes = 5)
    {
        $this->otpCode = $otpCode;
        $this->minutes = $minutes;
        $this->logoUrl = asset('logo2.png');
        $this->websiteName = config('app.name');
    }

    public function build(): self
    {
        return $this->subject(__('user::app.auth.otp.otp_email_subject'))
            ->markdown('auth::emails.user_otp', [
                'otpCode'     => $this->otpCode,
                'minutes'     => $this->minutes,
                'logoUrl'     => $this->logoUrl,
                'websiteName' => $this->websiteName,
            ]);
    }
}
