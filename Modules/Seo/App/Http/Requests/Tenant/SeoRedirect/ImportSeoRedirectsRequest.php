<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoRedirect;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ImportSeoRedirectsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:2048'],
            'dry_run' => ['required', 'boolean'],
        ];
    }
}
