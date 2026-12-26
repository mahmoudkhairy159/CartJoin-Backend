<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\FlaggedListQueryRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;

abstract class ShipmentListRequest extends FlaggedListQueryRequest
{
    protected const FLAG = 'attentionOnly';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('orderId'),
            'status' => ['nullable', 'integer', Rule::enum(ShipmentStatus::class)],
        ];
    }
}
