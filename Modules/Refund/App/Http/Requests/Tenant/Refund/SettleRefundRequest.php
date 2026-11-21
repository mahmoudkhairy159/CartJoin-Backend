<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class SettleRefundRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:1000'],
            // BE-4: manual settlement evidence. The reference (bank/COD
            // receipt number) is mandatory; the proof file follows the
            // payment-proof upload rules (PDF/JPG/PNG, 5 MB).
            'settlement_reference' => ['required', 'string', 'max:255'],
            // No `image` rule: it rejects PDFs, which would contradict the
            // mimes list and block the most common form of a bank receipt
            // (mirrors UploadPaymentProofRequest).
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'settlement_reference.required' => __('refund::app.refunds.settlement-reference-required'),
            'proof.mimes' => __('refund::app.refunds.proof-invalid-format'),
            'proof.max' => __('refund::app.refunds.proof-too-large'),
        ];
    }

    public function proofFile(): ?UploadedFile
    {
        return $this->hasFile('proof') ? $this->file('proof') : null;
    }
}
