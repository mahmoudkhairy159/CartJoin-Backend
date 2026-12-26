<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\User;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;

final class ListTransactionsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        $date = ['bail', 'nullable', 'string', 'date_format:Y-m-d,Y-m-d H:i:s,Y-m-d H:i:s.u,Y-m-d H:i:s.v'];

        return [
            ...Arr::only(parent::rules(), ['page', 'per_page']),
            'type' => ['nullable', 'integer', Rule::enum(LoyaltyTransactionType::class)],
            'from' => $date,
            'to' => $date,
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            $data = $validator->getData();
            if (! isset($data['from'], $data['to']) || $validator->errors()->hasAny(['from', 'to'])) {
                return;
            }

            $end = CarbonImmutable::parse($data['to'], 'UTC');
            if (strlen($data['to']) === 10) {
                $end = $end->endOfDay();
            }
            if (CarbonImmutable::parse($data['from'], 'UTC')->greaterThan($end)) {
                $validator->errors()->add('to', __('validation.after_or_equal', ['attribute' => 'to', 'date' => 'from']));
            }
        }];
    }
}
