<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant\Payment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RejectManualCaptureRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('payment::app.manual-capture.reason-required'),
            'reason.max' => __('payment::app.manual-capture.reason-too-long'),
        ];
    }
}
