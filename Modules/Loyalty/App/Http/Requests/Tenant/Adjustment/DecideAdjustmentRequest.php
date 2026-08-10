<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Adjustment;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class DecideAdjustmentRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision_note' => ['required', 'string', 'max:2000'],
            'password' => ['required', 'string', 'current_password:tenant-api'],
        ];
    }
}
