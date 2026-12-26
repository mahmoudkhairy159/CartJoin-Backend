<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Illuminate\Foundation\Http\FormRequest;

final class ResolveWalletCaseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'resolution_note' => ['required', 'string', 'max:2000'],
            'revision' => ['nullable', 'integer', 'min:1'],
            'request_key' => ['nullable', 'uuid'],
        ];
    }
}
