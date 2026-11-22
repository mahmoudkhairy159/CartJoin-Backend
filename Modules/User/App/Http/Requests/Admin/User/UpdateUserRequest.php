<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin\User;

use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email) && trim($email) === '') {
            $this->merge(['email' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $userId = $this->route('id') ?? $this->route('user');
        $existing = DB::table('users')->where('id', $userId)->first(['tenant_id', 'email', 'phone']);

        return [
            'name' => ['nullable', 'string', 'min:3', 'max:255'],
            'email' => ['bail', 'nullable', 'string', 'max:255', function (string $attribute, string $value, \Closure $fail) use ($existing): void {
                if ($existing && mb_strtolower(trim($value)) !== mb_strtolower(trim((string) $existing->email))) {
                    $fail(__('auth::customer.contact_change_unavailable'));
                }
            }],
            'phone' => ['bail', 'nullable', 'string', 'max:32', function (string $attribute, string $value, \Closure $fail) use ($existing): void {
                if ($existing && PhoneNormalizer::normalizePhone($value) !== PhoneNormalizer::normalizePhone($existing->phone)) {
                    $fail(__('auth::customer.contact_change_unavailable'));
                }
            }],
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:10240'],
            'tenant_id' => ['sometimes', 'nullable', 'integer', 'exists:tenants,id',
                function (string $attribute, mixed $value, \Closure $fail) use ($existing): void {
                    if ($existing !== null && (int) $value !== (int) $existing->tenant_id) {
                        $fail(__('user::app.users.signup-origin-immutable'));
                    }
                },
            ],
        ];
    }
}
