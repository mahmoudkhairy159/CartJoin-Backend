<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ImportPayoutReconciliationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $reference = ['string', 'max:128', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._:\/-]*\z/D'];

        return [
            'tenant_id' => ['prohibited'],
            'bank_account_reference' => ['required', ...$reference],
            'statement_reference' => ['required', ...$reference],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:line_reference,transfer_reference,original_transfer_reference,payout_number,destination_reference,currency_code,amount,occurred_at,type'],
            'rows.*.line_reference' => ['required', ...$reference],
            'rows.*.transfer_reference' => ['required', ...$reference],
            'rows.*.original_transfer_reference' => ['nullable', 'prohibited_unless:rows.*.type,return', ...$reference],
            'rows.*.payout_number' => ['nullable', 'string', 'max:64', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D'],
            'rows.*.destination_reference' => ['nullable', 'string', 'max:255', 'regex:/\A[^\x00-\x1F\x7F]+\z/u'],
            'rows.*.currency_code' => ['required', 'string', 'regex:/\A[A-Za-z]{3}\z/D'],
            'rows.*.amount' => ['required', 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/D'],
            'rows.*.occurred_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'],
            'rows.*.type' => ['required', 'in:transfer,return'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($validator->validated()['rows'] as $index => $row) {
                if (bccomp($row['amount'], '0.00', 2) <= 0) {
                    $validator->errors()->add("rows.{$index}.amount", __('settlementpayout::app.reconciliation.positive-amount'));
                }
                $occurredAt = CarbonImmutable::parse($row['occurred_at'], 'UTC')->utc();
                if ($occurredAt->year < 1000 || $occurredAt->isFuture()) {
                    $validator->errors()->add("rows.{$index}.occurred_at", __('settlementpayout::app.reconciliation.invalid-time'));
                }
            }
        }];
    }
}
