<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Vendor;

use Modules\SettlementPayout\App\Http\Requests\PayoutIndexRequest;

final class ListPayoutsRequest extends PayoutIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }

    protected function reconciliationRules(): array
    {
        return [];
    }
}
