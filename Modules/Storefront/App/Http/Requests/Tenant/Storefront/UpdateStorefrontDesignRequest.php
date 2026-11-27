<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use Closure;

class UpdateStorefrontDesignRequest extends StorefrontDesignRevisionRequest
{
    private const TEMPLATE_KEYS = [
        'shop', 'product', 'vendors', 'vendor', 'brands', 'flash', 'branches',
        'faqs', 'journal', 'page', 'cart', 'checkout', 'account', 'orders',
        'invoice', 'returns', 'wishlist', 'reviews', 'wallet', 'loyalty',
        'gift_cards', 'payments', 'profile', 'notifications', 'support',
        'tracking', 'sign_in', 'forgot', 'verify', 'reset_password',
        'maintenance', 'not_found',
        'home_quote', 'home_story', 'home_chapters', 'home_ribbon', 'home_brand_wall',
    ];

    private const SECTION_KEYS = [
        'hero', 'makers', 'departments', 'newest', 'promotions', 'featured',
        'chapters', 'ribbon', 'brand_wall', 'quote', 'story', 'trust',
    ];

    public function rules(): array
    {
        $rules = parent::rules() + [
            'design' => ['present', 'array:site_name,logo_url,hero,colors,templates,sections,chrome,announcement_text'],
            'design.site_name' => ['nullable', 'string', 'max:120'],
            'design.logo_url' => $this->imageUrlRules(),
            'design.hero' => ['nullable', 'array:en,ar'],
            'design.colors' => ['nullable', 'array:noir,ivory'],
            'design.templates' => ['nullable', 'array:'.implode(',', self::TEMPLATE_KEYS)],
            'design.sections' => ['nullable', 'array:'.implode(',', self::SECTION_KEYS)],
            'design.chrome' => ['nullable', 'array:favicon_url,share_image_url'],
            'design.chrome.favicon_url' => $this->imageUrlRules(),
            'design.chrome.share_image_url' => $this->imageUrlRules(),
            'design.announcement_text' => ['nullable', 'array:en,ar'],
            'design.announcement_text.*' => ['nullable', 'string', 'max:255'],
        ];

        foreach (['en', 'ar'] as $locale) {
            $path = 'design.hero.'.$locale;
            $rules[$path] = ['nullable', 'array:heading,description,primary_label,secondary_label'];
            $rules[$path.'.heading'] = ['nullable', 'string', 'max:180'];
            $rules[$path.'.description'] = ['nullable', 'string', 'max:1200'];
            $rules[$path.'.primary_label'] = ['nullable', 'string', 'max:80'];
            $rules[$path.'.secondary_label'] = ['nullable', 'string', 'max:80'];
        }

        foreach (['noir', 'ivory'] as $theme) {
            $path = 'design.colors.'.$theme;
            $rules[$path] = ['nullable', 'array:background,text,accent,accent_text'];
            foreach (['background', 'text', 'accent', 'accent_text'] as $token) {
                $rules[$path.'.'.$token] = ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/iD'];
            }
        }

        foreach (self::TEMPLATE_KEYS as $template) {
            $path = 'design.templates.'.$template;
            $rules[$path] = ['nullable', 'array:en,ar'];
            foreach (['en', 'ar'] as $locale) {
                $rules[$path.'.'.$locale] = ['nullable', 'array:heading,description'];
                $rules[$path.'.'.$locale.'.heading'] = ['nullable', 'string', 'max:180'];
                $rules[$path.'.'.$locale.'.description'] = ['nullable', 'string', 'max:1200'];
            }
        }

        foreach (self::SECTION_KEYS as $section) {
            $rules['design.sections.'.$section] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    private function imageUrlRules(): array
    {
        return [
            'bail', 'nullable', 'string', 'max:2048', 'url:http,https',
            function (string $attribute, string $value, Closure $fail): void {
                $parts = parse_url($value);
                if ($parts === false || isset($parts['user']) || isset($parts['pass']) || str_contains($value, chr(92))
                    || (($parts['scheme'] ?? null) === 'http' && (! app()->environment('local')
                        || ! in_array($parts['host'] ?? null, ['localhost', '127.0.0.1'], true)))) {
                    $fail('storefront::app.design.logo-url')->translate();
                }
            },
        ];
    }
}
