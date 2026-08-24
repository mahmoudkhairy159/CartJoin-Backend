<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

class UpdateVendorRoleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $roleId = (int) $this->route('id');
        $vendorId = VendorRole::query()->whereKey($roleId)->value('vendor_id');

        foreach ($supportedLocales as $locale) {
            $nameUnique = Rule::unique('vendor_role_translations', 'name')
                ->where('locale', $locale)
                ->ignore($roleId, 'vendor_role_id');

            if ($vendorId) {
                $nameUnique->where(function ($query) use ($vendorId) {
                    $query->whereIn('vendor_role_id', function ($sub) use ($vendorId) {
                        $sub->select('id')->from('vendor_roles')->where('vendor_id', $vendorId);
                    });
                });
            }

            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                $nameUnique,
            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
                'min:3',
            ];
        }

        $rules['permission_type'] = ['required', 'in:all,custom'];
        $rules['permissions'] = ['array', 'required_if:permission_type,custom'];
        $rules['permissions.*'] = ['string', Rule::in(VendorAclPermissionKeys::all())];

        return $rules;
    }
}
