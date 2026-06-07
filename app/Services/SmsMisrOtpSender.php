<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;
use RuntimeException;

class SmsMisrOtpSender
{
    public function send(string $mobile, string $otp): bool
    {
        try {
            $baseUrl = rtrim((string) config('smsmisr.base_url'), '/');
            if ($baseUrl === '' || ! config('smsmisr.username') || ! config('smsmisr.password')) {
                Log::warning('SMSMisr not configured; skipping OTP send.', [
                    'mobile' => $mobile,
                ]);

                return false;
            }

            $response = Http::retry((int) config('smsmisr.retry_times', 2), 200)
                ->timeout((int) config('smsmisr.timeout_seconds', 10))
                ->asForm()
                ->post($baseUrl.'/api/OTP/', [
                    'environment' => config('smsmisr.environment'),
                    'username' => config('smsmisr.username'),
                    'password' => config('smsmisr.password'),
                    'sender' => config('smsmisr.sender'),
                    'mobile' => $mobile,
                    'template' => config('smsmisr.otp_template'),
                    'language' => config('smsmisr.language'),
                    'otp' => $otp,
                ]);

            if (! $response->successful()) {
                Log::error('SMSMisr request failed.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'mobile' => $mobile,
                ]);

                return false;
            }

            $payload = $response->json();
            $providerCode = '';
            if (is_array($payload)) {
                $providerCode = (string) ($payload['Code'] ?? $payload['code'] ?? $payload['STATUS'] ?? $payload['status'] ?? '');
            } else {
                $providerCode = trim((string) $response->body());
            }
            $providerCode = trim($providerCode);

            if ($providerCode !== '4901') {
                Log::error('SMSMisr error code.', [
                    'code' => $providerCode,
                    'payload' => $payload,
                    'mobile' => $mobile,
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::error('SMSMisr OTP send crashed.', [
                'error' => $e->getMessage(),
                'mobile' => $mobile,
            ]);

            return false;
        }
    }
}
