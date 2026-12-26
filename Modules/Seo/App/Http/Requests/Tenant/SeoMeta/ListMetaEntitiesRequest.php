<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoMeta;

final class ListMetaEntitiesRequest extends MetaEntityRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => ['nullable', 'string']];
    }
}
