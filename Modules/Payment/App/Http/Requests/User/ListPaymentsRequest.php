<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\User;

use Modules\Payment\App\Http\Requests\PaymentIndexRequest;

final class ListPaymentsRequest extends PaymentIndexRequest
{
    public function authorize(): bool
    {
        return $this->user('user-api') !== null;
    }
}
