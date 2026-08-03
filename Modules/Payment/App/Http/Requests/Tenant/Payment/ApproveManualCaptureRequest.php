<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant\Payment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ApproveManualCaptureRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [];
    }
}
