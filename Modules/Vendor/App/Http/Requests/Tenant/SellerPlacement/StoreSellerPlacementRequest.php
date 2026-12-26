<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\SellerPlacement;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSellerPlacementRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:now'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at'],
        ];
    }
}
