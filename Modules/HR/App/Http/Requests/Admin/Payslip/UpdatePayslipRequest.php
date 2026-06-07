<?php

declare(strict_types=1);

namespace Modules\HR\App\Http\Requests\Admin\Payslip;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdatePayslipRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'pay_year' => ['required', 'integer', 'min:2000', 'max:' . date('Y')],
            'pay_month' => ['required', 'integer', 'min:1', 'max:12'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10000']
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
            // Get the payslip ID from route parameter
            $id = $this->route()->parameter('id');

            if ($id && $this->filled(['pay_year', 'pay_month'])) {
                // Get the existing payslip to check its driver_id
                $payslip = \Modules\HR\App\Models\Payslip::find($id);

                if ($payslip) {
                    // Check if another payslip with same driver_id, year, month exists
                    $exists = \Modules\HR\App\Models\Payslip::where('driver_id', $payslip->driver_id)
                        ->where('pay_year', $this->pay_year)
                        ->where('pay_month', $this->pay_month)
                        ->where('id', '!=', $id)
                        ->exists();

                    if ($exists) {
                        $validator->errors()->add('pay_month', __('hr::app.admin.payslips.duplicate_payslip'));
                    }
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
