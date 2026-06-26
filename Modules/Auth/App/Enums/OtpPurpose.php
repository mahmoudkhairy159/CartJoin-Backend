<?php

declare(strict_types=1);

namespace Modules\Auth\App\Enums;

enum OtpPurpose: string
{
    case RegisterVerification = 'register_verification';
    case PhoneVerification = 'phone_verification';
    case PhoneChange = 'phone_change';
    case PasswordReset = 'password_reset';
    case Existing = 'existing';
}
