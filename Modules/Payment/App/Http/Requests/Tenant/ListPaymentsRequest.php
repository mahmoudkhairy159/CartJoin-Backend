<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant;

use Modules\Payment\App\Http\Requests\PaymentIndexRequest;

final class ListPaymentsRequest extends PaymentIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }
}
