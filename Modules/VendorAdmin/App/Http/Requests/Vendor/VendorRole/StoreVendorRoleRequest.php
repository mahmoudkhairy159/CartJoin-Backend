<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorRole;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

/**
 * GAP-002: vendor-portal role creation. vendor_id is intentionally NOT
 * accepted from the body — the controller derives it from the authenticated
 * vendor admin. Translatable name/description mirror TenantRole.
 */
class StoreVendorRoleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $vendorId = Auth::guard('vendor-api')->user()?->vendor_id;

        foreach ($supportedLocales as $locale) {
            $nameUnique = Rule::unique('vendor_role_translations', 'name')
                ->where('locale', $locale);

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
