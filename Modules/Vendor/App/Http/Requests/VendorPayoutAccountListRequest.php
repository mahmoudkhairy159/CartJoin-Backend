<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests;

abstract class VendorPayoutAccountListRequest extends VendorListRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        $value = $data['isVerified'] ?? null;

        if (is_string($value) && $value !== '') {
            $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($normalized !== null) {
                $data['isVerified'] = $normalized;
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'provider' => ['nullable', 'string', 'max:100'],
            'isVerified' => ['nullable', 'boolean'],
        ];
    }
}
