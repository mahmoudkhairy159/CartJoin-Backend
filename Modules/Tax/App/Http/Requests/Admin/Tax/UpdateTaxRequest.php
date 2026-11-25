<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Requests\Admin\Tax;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tax\App\Models\Tax;

class UpdateTaxRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        $tax = Tax::withoutActiveScope()->find((int) ($this->route('tax') ?? $this->route('id')));
        $rules['tenant_id'] = ['sometimes', Rule::exists('tenants', 'id')
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $tax?->tenant_id))];
        $rules['code'] = ['required', 'string', 'max:50', 'unique:taxes,code,'.$this->route('tax')];
        $rules['rate'] = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'];
        $rules['country_id'] = ['required', Rule::exists('countries', 'id')
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $tax?->country_id))];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
