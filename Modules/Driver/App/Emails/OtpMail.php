<?php

namespace Modules\Driver\App\Emails;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;
    public $otpCode;

    protected $minutes;
    protected $logoUrl;
    protected $websiteName;
    public function __construct(string $otpCode, int $minutes = 5)
    {
        $this->otpCode = $otpCode;
        $this->minutes = $minutes;
        // $this->logoUrl = asset('logo.png'); // Adjust logo path
        $this->logoUrl = asset('logo2.png'); // Adjust logo path
        $this->websiteName = config('app.name');   // Application name from config
    }

    /**
     * Build the message.
     */
    public function build(): self
    {
        return $this->subject(__('driver::app.auth.otp.otp_email_subject'))
            ->markdown('driver::emails.driver_otp', [
                'otpCode' => $this->otpCode,
                'minutes' => $this->minutes,
                'logoUrl' => $this->logoUrl,
                'websiteName' => $this->websiteName,
            ]);
    }
}
