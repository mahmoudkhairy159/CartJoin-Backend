<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Admin\Banner;

use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateBannerRequest extends BaseFormRequest
{
    /**
     * Admin (platform-admin) banner update request.
     *
     * `tenant_id` is intentionally omitted from the rules — it is
     * immutable after creation.  The admin create request (StoreBannerRequest)
     * is the one that supplies `tenant_id` as a Principle I carve-out;
     * updates may not re-assign a banner to a different tenant.
     */

    /**
     * Get the validation rules that apply to the request.
     * tenant_id is intentionally omitted — immutable after create.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.subtitle'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['image'] = ['nullable', 'image'];
        $rules['mobile_image'] = ['nullable', 'image'];
        $rules['link_url'] = ['nullable', 'url', 'max:255'];
        $rules['link_target'] = ['nullable', 'string', 'in:_self,_blank,_parent,_top'];
        $rules['placement'] = ['required', 'integer', Rule::in(BannerPlacement::values())];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];
        $rules['starts_at'] = ['nullable', 'date'];
        $rules['ends_at'] = ['nullable', 'date', 'after_or_equal:starts_at'];

        return $rules;
    }
}
