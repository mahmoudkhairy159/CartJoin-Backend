<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class GuestTrackingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'order_number' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:32'],
            'code' => [$this->routeIs('guest-api.tracking.show') ? 'required' : 'prohibited', 'digits:6'],
        ];
    }
}
