<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\UserAddress;

use App\Support\PhoneNormalizer;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\User\App\Enums\UserAddressType;
use Modules\User\App\Traits\ValidatesAddressArea;

class StoreUserAddressRequest extends BaseFormRequest
{
    use ValidatesAddressArea;

    /**
     * Get the validation rules that apply to the request.
     *
     * user_id and tenant_id are intentionally NOT accepted from the body —
     * they are resolved from guard context in the service (Constitution
     * Principle I).
     *
     * DATA-001 — Area IDs must exist, be active, and correlate
     * (country -> state -> city); phone is normalized/validated the same
     * way Auth normalizes login phones.
     */
    public function rules(): array
    {
        return array_merge(
            [
                'type' => ['sometimes', 'integer', Rule::in(UserAddressType::getValues())],
                'label' => ['nullable', 'string', 'max:100'],
                'phone' => ['nullable', 'string', 'regex:/^\+?\d{10,15}$/'],
                'address' => ['required', 'string', 'max:500'],
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'postal_code' => ['nullable', 'string', 'max:20'],
            ],
            $this->areaRules($this->only(['country_id', 'state_id'])),
        );
    }

    protected function passedValidation(): void
    {
        $normalized = PhoneNormalizer::normalizePhone($this->input('phone'));
        if ($normalized !== null) {
            $this->merge(['phone' => '+'.$normalized]);
        }
    }
}
