<?php

namespace Modules\User\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Modules\User\App\Emails\OtpMail;

class SendOtpCodeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $user;
    protected $otpCode;

    /**
     * Create a new job instance.
     */


    public function __construct($user, $otpCode)
    {
        $this->user = $user;
        $this->otpCode = $otpCode;
    }
    /**
     * Execute the job.
     */
    public function handle(): void
    {

        $this->sendMail();
    }


    protected function sendMail()
    {

        Mail::to($this->user->email)->send(new OtpMail($this->otpCode));
    }


    // protected function sendSms()
    // {
    //     $message = __('user::app.auth.otp.otp_code_sms_message', ['otp' => $this->otpCode, 'minutes' => 5]);
    //     return (new SmsMessage)
    //         ->to($this->user->phone)
    //         ->message($message)
    //         ->send();
    // }
}
