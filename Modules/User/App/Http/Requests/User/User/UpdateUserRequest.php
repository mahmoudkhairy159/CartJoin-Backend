<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('users', 'phone')->where('tenant_id', $tenantId)->ignore(Auth::id()),
            ],

        ];
    }
}
