<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Vendor;

use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Refund\App\Enums\RefundStatus;

final class ListRefundsRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'integer', Rule::enum(RefundStatus::class)],
            'orderId' => ['nullable', 'integer', 'min:1'],
            'paymentId' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            ...ListDateRange::rules(),
        ];
    }

    public function after(): array
    {
        return [ListDateRange::validate(...)];
    }
}
