<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AddTrackingRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
        ];
    }
}
