<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class AuditFiltersRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $date = ['bail', 'required_with:dateRange', 'string', 'date_format:Y-m-d,Y-m-d H:i:s,Y-m-d H:i:s.u,Y-m-d H:i:s.v'];

        return [
            'search' => ['sometimes', 'nullable', 'string'],
            'event' => ['sometimes', 'nullable', 'string'],
            'subjectType' => ['sometimes', 'nullable', 'string'],
            'subjectId' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'causerType' => ['sometimes', 'nullable', 'string'],
            'causerId' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.0' => $date,
            'dateRange.1' => $date,
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('dateRange')) {
                return;
            }

            [$from, $to] = $this->input('dateRange');
            $end = CarbonImmutable::parse($to, 'UTC');
            if (strlen($to) === 10) {
                $end = $end->endOfDay();
            }
            if (CarbonImmutable::parse($from, 'UTC')->greaterThan($end)) {
                $validator->errors()->add('dateRange.1', __('validation.after_or_equal', [
                    'attribute' => 'dateRange.1', 'date' => 'dateRange.0',
                ]));
            }
        }];
    }

    public function filters(): array
    {
        return $this->safe()->except(['page', 'per_page']);
    }

    protected function paginationRules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
