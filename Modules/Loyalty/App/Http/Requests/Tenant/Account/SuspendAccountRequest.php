<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Account;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class SuspendAccountRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
