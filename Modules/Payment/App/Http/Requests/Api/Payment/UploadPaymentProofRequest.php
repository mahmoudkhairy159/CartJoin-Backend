<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Api\Payment;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UploadPaymentProofRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'proof' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:5120',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'proof.required' => __('payment::app.payment-proof.proof-required'),
            'proof.image' => __('payment::app.payment-proof.proof-must-be-image'),
            'proof.mimes' => __('payment::app.payment-proof.proof-invalid-format'),
            'proof.max' => __('payment::app.payment-proof.proof-too-large'),
        ];
    }

    /**
     * Map the file input to the key expected by PaymentService::uploadProof().
     */
    public function proofFile(): UploadedFile
    {
        return $this->file('proof');
    }
}
