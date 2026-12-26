<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Vendor;

use Modules\SettlementPayout\App\Http\Requests\SettlementLineIndexRequest;

final class ListSettlementLinesRequest extends SettlementLineIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }
}
