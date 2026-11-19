<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Tenant\Banner;

use Illuminate\Validation\Rule;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class BannerDestinationOptionsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(BannerDestinationType::keys())],
            'search' => ['nullable', 'string', 'max:100'],
            'id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
