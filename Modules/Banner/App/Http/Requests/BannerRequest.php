<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests;

use Closure;
use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class BannerRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.title'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.subtitle'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string', 'max:255'];
        }

        return $rules + [
            'image' => ['nullable', 'image'],
            'mobile_image' => ['nullable', 'image'],
            'link_url' => [
                'bail', 'nullable', 'string', 'max:255',
                Rule::anyOf(['url:http,https', 'regex:~^/(?!/)[^\x00-\x20\x5c\x7f]*\z~']),
                function (string $attribute, string $value, Closure $fail): void {
                    $parts = parse_url($value);
                    if ($parts === false || isset($parts['user']) || isset($parts['pass']) || str_contains($value, chr(92))) {
                        $fail('validation.url')->translate();
                    }
                },
            ],
            'link_target' => ['nullable', 'string', 'in:_self,_blank,_parent,_top'],
            'destination_type' => ['nullable', 'string', Rule::in(BannerDestinationType::keys())],
            'destination_id' => [
                'nullable', 'required_with:destination_type', 'integer', 'min:1',
                Rule::prohibitedIf(fn (): bool => ! $this->filled('destination_type')),
            ],
            'placement' => ['required', 'integer', Rule::in(BannerPlacement::values())],
            'sort_order' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['required', 'in:0,1'],
            'draft' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }
}
