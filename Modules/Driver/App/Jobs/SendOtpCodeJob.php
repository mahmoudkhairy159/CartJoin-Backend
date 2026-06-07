<?php

namespace Modules\Driver\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Modules\Driver\App\Emails\OtpMail;

class SendOtpCodeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $driver;
    protected $otpCode;

    /**
     * Create a new job instance.
     */


    public function __construct($driver, $otpCode)
    {
        $this->driver = $driver;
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

        Mail::to($this->driver->email)->send(new OtpMail($this->otpCode));
    }



}
