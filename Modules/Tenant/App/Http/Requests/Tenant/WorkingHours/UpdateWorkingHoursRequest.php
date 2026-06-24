<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\WorkingHours;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Enums\WeekDay;

class UpdateWorkingHoursRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'working_days' => ['required', 'array'],
            'working_days.*.day' => ['required', 'integer', 'in:'.implode(',', array_column(WeekDay::cases(), 'value'))],
            'working_days.*.is_open' => ['required', 'in:0,1'],
            'working_days.*.slots' => ['array', 'required_if:working_days.*.is_open,true'],
            'working_days.*.slots.*.from' => ['required_with:working_days.*.slots', 'date_format:H:i'],
            'working_days.*.slots.*.to' => ['required_with:working_days.*.slots', 'date_format:H:i'],
        ];
    }
}
