<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PublishFeatureReleaseNoticeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenant_ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'tenant_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'title' => ['required', 'array:en,ar'],
            'title.en' => ['required', 'string', 'max:140'],
            'title.ar' => ['required', 'string', 'max:140'],
            'body' => ['required', 'array:en,ar'],
            'body.en' => ['required', 'string', 'max:2000'],
            'body.ar' => ['required', 'string', 'max:2000'],
        ];
    }
}
