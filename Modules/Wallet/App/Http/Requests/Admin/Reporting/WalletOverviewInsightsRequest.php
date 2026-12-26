<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Reporting;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

final class WalletOverviewInsightsRequest extends WalletOverviewRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'days' => ['nullable', 'integer', 'min:7', 'max:90'],
            'limit' => ['nullable', 'integer', 'min:3', 'max:10'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'errors' => $validator->errors(),
            'message' => __('wallet::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
