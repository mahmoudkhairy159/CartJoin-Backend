<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BillingActionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = match ($this->route()->getActionMethod()) {
            'enroll','quote' => ['plan_id' => ['required', 'integer']],
            'change' => ['quote_id' => ['required', 'uuid'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:100']],
            'testPayment' => ['event_id' => ['required', 'string', 'min:16', 'max:120'], 'succeeded' => ['required', 'boolean']],
            'updateAutomaticRenewal' => ['enabled' => ['required', 'boolean'], 'invoice_id' => ['required_if:enabled,true,1', 'nullable', 'integer', 'min:1']],
            'cancel' => ['cancel_at_period_end' => ['required', 'boolean']],
            'voidInvoice' => ['reason' => ['required', 'string', 'min:10', 'max:1000']],
            'publishDraft' => ['draft_revision' => ['required', 'integer', 'min:1']],
            'requestCorrections', 'linkDuplicate' => ['revision' => ['required', 'integer', 'min:1'], 'review_notes' => ['required', 'string', 'min:10', 'max:2000']],
            'claimApplication' => ['revision' => ['required', 'integer', 'min:1']],
            'approveApplication' => ['plan_id' => ['required', 'integer'], 'review_notes' => ['required', 'string', 'min:10', 'max:1400'],
                'revision' => ['sometimes', 'integer', 'min:1'], 'duplicate_override' => ['sometimes', 'string', 'min:10', 'max:500']],
            'rejectApplication' => ['review_notes' => ['required', 'string', 'min:10', 'max:2000']],
            default => [],
        };

        return ['tenant_id' => ['prohibited'], ...$rules];
    }
}
