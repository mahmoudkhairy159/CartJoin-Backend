<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Admin\Banner;

use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreBannerRequest extends BaseFormRequest
{
    /**
     * Admin (platform-admin) banner creation request.
     *
     * Principle I carve-out: the `tenant_id` rule below is the one
     * sanctioned exception to the "never from the request body" rule.
     * Platform Admin is the only actor permitted to write across tenants,
     * so it must supply a validated `tenant_id` in the payload.  The
     * service (BannerService::createOne) passes it straight through for
     * the admin guard only — scoped guards (tenant/user) never trust the
     * body and always stamp from the authenticated user.
     */

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // Per-locale translated fields (flat keys, handled by Astrotomic).
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.subtitle'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['image'] = ['nullable', 'image'];
        $rules['mobile_image'] = ['nullable', 'image'];
        $rules['link_url'] = ['nullable', 'url', 'max:255'];
        $rules['link_target'] = ['nullable', 'string', 'in:_self,_blank,_parent,_top'];
        $rules['placement'] = ['required', 'integer', Rule::in(BannerPlacement::values())];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];
        $rules['starts_at'] = ['nullable', 'date'];
        $rules['ends_at'] = ['nullable', 'date', 'after_or_equal:starts_at'];

        return $rules;
    }
}
