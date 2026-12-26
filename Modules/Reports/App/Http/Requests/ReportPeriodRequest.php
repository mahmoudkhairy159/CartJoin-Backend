<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class ReportPeriodRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        $data += ['period' => 'daily', 'from' => now('UTC')->toDateString()];

        return $data + ['to' => $data['from']];
    }

    public function rules(): array
    {
        $date = ['bail', 'required', 'string', 'date_format:Y-m-d', 'not_regex:/^0000-/'];

        return [
            'period' => ['required', 'string', 'in:daily,weekly,monthly'],
            'from' => $date,
            'to' => [...$date, 'after_or_equal:from'],
        ];
    }

    /** @return array{string,string,string} */
    public function period(): array
    {
        return [$this->validated('period'), $this->validated('from'), $this->validated('to')];
    }
}
