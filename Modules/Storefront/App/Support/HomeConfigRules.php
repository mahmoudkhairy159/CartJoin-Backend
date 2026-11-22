<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Support;

use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Category\App\Models\Category;

final class HomeConfigRules
{
    public static function forTenant(?int $tenantId, bool $required): array
    {
        return [
            'home_config' => [...($required ? ['required'] : ['sometimes', 'nullable']), 'array:sections'],
            'home_config.sections' => ['sometimes', 'array', 'list'],
            'home_config.sections.*' => ['array:type,placement,category_id,label,labels,limit'],
            'home_config.sections.*.type' => ['required', 'string', Rule::in([
                'banner_placement',
                'featured_category',
                'featured_products',
            ])],
            'home_config.sections.*.placement' => [
                'required_if:home_config.sections.*.type,banner_placement',
                'string',
                Rule::in([BannerPlacement::HOMEPAGE_HERO->key(), BannerPlacement::HOMEPAGE_PROMO->key()]),
            ],
            'home_config.sections.*.category_id' => [
                'required_if:home_config.sections.*.type,featured_category',
                'integer',
                'min:1',
                Rule::exists(Category::class, 'id')->where('tenant_id', $tenantId)->where('is_active', Category::IS_ACTIVE),
            ],
            'home_config.sections.*.label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'home_config.sections.*.labels' => ['sometimes', 'nullable', 'array:en,ar'],
            'home_config.sections.*.labels.*' => ['nullable', 'string', 'max:100'],
            'home_config.sections.*.limit' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ];
    }
}
