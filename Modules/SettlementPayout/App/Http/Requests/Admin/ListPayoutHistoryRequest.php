<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Admin;

use Modules\SettlementPayout\App\Http\Requests\PayoutHistoryRequest;

final class ListPayoutHistoryRequest extends PayoutHistoryRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }

    protected function tenantScope(): ?int
    {
        return null;
    }
}
