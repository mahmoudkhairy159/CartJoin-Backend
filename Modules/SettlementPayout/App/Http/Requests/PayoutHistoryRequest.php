<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;

abstract class PayoutHistoryRequest extends ListQueryRequest
{
    abstract protected function tenantScope(): ?int;

    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Valid requests already check ownership in listPayoutHistory. Only
        // repeat that guard on failure so a foreign ID always returns 404.
        $this->container->make(SettlementPayoutServiceInterface::class)
            ->requireHistoryPayout($this->tenantScope(), (int) $this->route('payout'));

        parent::failedValidation($validator);
    }
}
