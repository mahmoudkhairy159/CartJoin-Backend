<?php

declare(strict_types=1);

namespace Modules\Cms\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Cms\App\Support\CmsContent;

/**
 * A CMS link or media URL, checked at the FormRequest so a bad value is a 422
 * on its own field instead of a late service exception or a silent drop at
 * render time. The rule itself lives in {@see CmsContent::url()}: a path that
 * starts with a single `/`, or an absolute http(s) URL with a host and no
 * credentials, whitespace or backslashes. With `httpsOnly`, an absolute URL
 * must use https (see {@see CmsContent::imageUrl()}).
 */
final class CmsUrlRule implements ValidationRule
{
    public function __construct(private readonly bool $httpsOnly = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $content = app(CmsContent::class);
        $valid = is_string($value)
            && ($this->httpsOnly ? $content->imageUrl($value) : $content->url($value)) !== null;

        if (! $valid) {
            $fail($this->httpsOnly ? 'cms::app.publication.invalid-image-url' : 'cms::app.publication.invalid-url')->translate();
        }
    }
}
