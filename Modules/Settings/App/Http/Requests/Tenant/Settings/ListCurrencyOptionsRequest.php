<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Tenant\Settings;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListCurrencyOptionsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => ['nullable', 'string']];
    }
}
