<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Admin;

use Modules\SettlementPayout\App\Http\Requests\SettlementIndexRequest;

final class ListSettlementsRequest extends SettlementIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }
}
