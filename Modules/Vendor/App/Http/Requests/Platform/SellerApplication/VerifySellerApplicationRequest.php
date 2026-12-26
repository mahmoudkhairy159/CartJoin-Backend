<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Platform\SellerApplication;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class VerifySellerApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:254'],
            'code' => ['required', 'string', 'size:48'],
            'password' => ['required', 'confirmed', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()],
        ];
    }
}
