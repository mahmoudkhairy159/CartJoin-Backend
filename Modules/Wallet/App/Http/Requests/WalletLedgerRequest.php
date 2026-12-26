<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;

abstract class WalletLedgerRequest extends ListQueryRequest
{
    public function rules(): array
    {
        $date = ['nullable', 'string', 'date_format:Y-m-d,Y-m-d H:i:s,Y-m-d H:i:s.u,Y-m-d H:i:s.v'];

        return [
            'entry_type' => ['nullable', 'integer', Rule::enum(WalletLedgerEntryType::class)],
            'date_from' => $date,
            'date_to' => $date,
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            $data = $validator->getData();
            if ($validator->errors()->hasAny(['date_from', 'date_to']) || ! isset($data['date_from'], $data['date_to'])) {
                return;
            }

            $end = CarbonImmutable::parse($data['date_to'], 'UTC');
            if (strlen($data['date_to']) === 10) {
                $end = $end->endOfDay();
            }
            if (CarbonImmutable::parse($data['date_from'], 'UTC')->greaterThan($end)) {
                $validator->errors()->add('date_to', __('validation.after_or_equal', [
                    'attribute' => 'date_to', 'date' => 'date_from',
                ]));
            }
        }];
    }
}
