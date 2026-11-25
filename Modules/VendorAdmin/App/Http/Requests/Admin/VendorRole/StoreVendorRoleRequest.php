<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

class StoreVendorRoleRequest extends BaseFormRequest
{
    /**
     * Translatable name/description (en/ar) mirror TenantRole.
     *
     * Since `specs/031-vendor-admin-audit` (REQ-031-002), `vendor_id` is
     * required (Platform Admin creates a role for a specific vendor).
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $vendorId = $this->input('vendor_id');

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

        $rules['vendor_id'] = ['required', 'integer', Rule::exists('vendors', 'id')->where('is_active', 1)];
        $rules['permission_type'] = ['required', 'in:all,custom'];
        $rules['permissions'] = ['array', 'required_if:permission_type,custom'];
        $rules['permissions.*'] = ['string', Rule::in(VendorAclPermissionKeys::all())];

        return $rules;
    }
}
