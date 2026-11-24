<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RemovePushEndpointRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:2048']];
    }
}
