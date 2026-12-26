<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Refund\App\Enums\RefundStatus;

final class ListRefundsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('orderId', 'paymentId'),
            'status' => ['nullable', 'integer', Rule::enum(RefundStatus::class)],
        ];
    }
}
