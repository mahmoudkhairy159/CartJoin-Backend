<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Admin;

final class PlatformOverviewRequest extends PlatformScopeRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
