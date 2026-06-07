<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Admin\Payslip;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class StorePayslipRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        // Model fields validation based on actual Tenant model
        return [
            'driver_id' => ['required', 'exists:drivers,id'],
            'pay_year' => ['required', 'integer', 'min:2000', 'max:' . date('Y')],
            'pay_month' => ['required', 'integer', 'min:1', 'max:12'],
            'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10000'],
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Check for duplicate payslip (driver_id + pay_year + pay_month combination)
            if ($this->filled(['driver_id', 'pay_year', 'pay_month'])) {
                $exists = \Modules\HR\App\Models\Payslip::where('driver_id', $this->driver_id)
                    ->where('pay_year', $this->pay_year)
                    ->where('pay_month', $this->pay_month)
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('pay_month', __('hr::app.admin.payslips.duplicate_payslip'));
                }
            }
        });
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422
        ], 422));
    }
}
