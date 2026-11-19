<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests;

use Closure;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class StatementExportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $guard = $this->route('statement_guard');
        $wholeSecond = static function (string $attribute, mixed $value, Closure $fail): void {
            if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?:[T ][0-9]{2}:[0-9]{2}(?::[0-9]{2})?(?:Z|[+-][0-9]{2}:[0-9]{2})?)?$/D', $value) !== 1) {
                $fail('validation.date')->translate();
            }
        };
        $rules = [
            'currency_id' => ['required', 'integer', 'min:1'],
            'from' => ['bail', 'required', 'string', 'date', $wholeSecond],
            'to' => ['bail', 'required', 'string', 'date', 'after:from', $wholeSecond],
        ];
        if ($guard === 'admin-api') {
            $rules['tenant_id'] = ['required', 'integer', 'min:1'];
        }
        if ($guard !== 'vendor-api') {
            $rules['vendor_id'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }
}
