<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class StoreShipmentLabelRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'label' => [Rule::requiredIf(fn () => ! (app()->environment(['local', 'testing']) && config('shippingprovider.test_adapter_enabled') && ShippingProvider::query()->whereKey($this->input('provider_id'))->where('code', 'test')->exists())), 'file', 'mimes:pdf,zpl,png,jpg,jpeg', 'max:10240'],
            'provider_id' => ['required', 'integer', 'exists:shipping_providers,id'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
