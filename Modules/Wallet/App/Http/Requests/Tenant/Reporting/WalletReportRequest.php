<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class WalletReportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $export = $this->isMethod('post');
        $prefix = $export ? 'filters.' : '';
        $rules = [
            $prefix.'currency_id' => ['nullable', 'integer', 'min:1'],
            $prefix.'date_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            $prefix.'date_to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
        if ($this->filled($prefix.'date_from')) {
            $rules[$prefix.'date_to'][] = 'after_or_equal:'.$prefix.'date_from';
        }
        if ($export) {
            $rules['export_type'] = ['required', 'in:ledger,accounts,liability'];
            $rules['filters'] = ['nullable', 'array:date_from,date_to,currency_id'];
        }

        return $rules;
    }
}
