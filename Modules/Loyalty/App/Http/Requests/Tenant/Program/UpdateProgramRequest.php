<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Program;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class UpdateProgramRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/i'],
            'currency_id' => ['sometimes', 'integer', 'exists:currencies,id'],
            'timezone' => ['sometimes', 'timezone'],
        ];
    }
}
