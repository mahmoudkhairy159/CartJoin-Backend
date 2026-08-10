<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Role;

use Illuminate\Validation\Rule;
use Modules\Admin\App\Enums\RolePermissionType;
use Modules\Admin\App\Rules\ValidPermissionKeysRule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateRoleRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {

        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('role_translations', 'name')
                    ->where('locale', $locale)
                    ->ignore($this->route('id'), 'role_id'),
            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
                'min:6',
            ];
        }

        $rules['permission_type'] = ['required', 'in:all,custom'];
        $rules['permissions'] = [
            'array',
            'required_if:permission_type,custom',
            new ValidPermissionKeysRule(),
        ];
        $rules['permissions.*'] = ['string', 'distinct'];

        return $rules;
    }
}
