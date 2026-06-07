<?php

namespace Modules\Tenant\App\Http\Requests\Tenant\WorkingHours;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\App\Enums\WeekDay;

class UpdateWorkingHoursRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'working_days' => ['required', 'array'],
            'working_days.*.day' => ['required', 'integer', 'in:' . implode(',', array_column(WeekDay::cases(), 'value'))],
            'working_days.*.is_open' => ['required', 'in:0,1'],
            'working_days.*.slots' => ['array', 'required_if:working_days.*.is_open,true'],
            'working_days.*.slots.*.from' => ['required_with:working_days.*.slots', 'date_format:H:i'],
            'working_days.*.slots.*.to' => ['required_with:working_days.*.slots', 'date_format:H:i'],
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }
}
