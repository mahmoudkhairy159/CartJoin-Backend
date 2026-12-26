<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Vendor;

use Modules\SettlementPayout\App\Http\Requests\SettlementIndexRequest;

final class ListSettlementsRequest extends SettlementIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }
}
