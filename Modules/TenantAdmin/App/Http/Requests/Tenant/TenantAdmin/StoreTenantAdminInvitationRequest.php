<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class StoreTenantAdminInvitationRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $phone = $this->input('phone');
        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'phone' => is_string($phone) ? PhoneNormalizer::normalizePhone($phone) : $phone,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^[1-9]\d{9,14}$/'],
            'role_id' => ['required', 'integer', Rule::exists('tenant_roles', 'id')
                ->where('tenant_id', app(TenantContextInterface::class)->id())],
            'branch_ids' => ['sometimes', 'nullable', 'array', 'min:1', 'max:100'],
            'branch_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
