<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Admin\CmsPage;

use Illuminate\Foundation\Http\FormRequest;

/** Platform pages retain Laravel's native validation response. */
final class PreviewCmsPageRequest extends FormRequest
{
    public function rules(): array
    {
        return ['locale' => ['sometimes', 'required', 'in:en,ar']];
    }
}
