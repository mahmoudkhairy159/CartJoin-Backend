<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListFeatureFlagsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => ['nullable', 'string']];
    }
}
