<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests\Tenant;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BannerPerformanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.CarbonImmutable::today('UTC')->toDateString()],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'tenant_id' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->filled('from')) {
                    return;
                }
                $from = CarbonImmutable::parse($this->input('from'), 'UTC');
                $to = CarbonImmutable::parse($this->input('to'), 'UTC');
                if ($to->gte($from->addDays(180))) {
                    $validator->errors()->add('to', __('reports::banner-performance.date_range'));
                }
            },
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
