<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PaymentIndexRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return ['orderId' => ['sometimes', 'required', 'integer', 'min:1']];
    }
}
