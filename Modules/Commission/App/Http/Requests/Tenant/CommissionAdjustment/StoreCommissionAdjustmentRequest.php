<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\CommissionAdjustment;

use Modules\Commission\App\Http\Requests\ManualAdjustmentRequest;

final class StoreCommissionAdjustmentRequest extends ManualAdjustmentRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'idempotency_key' => ['required', 'string', 'max:64'],
            'metadata.idempotency_key' => ['missing'],
        ];
    }
}
