<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use App\Support\PhoneNormalizer;

trait NormalizesPhoneIdentity
{
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->filled('phone') && PhoneNormalizer::normalizePhone((string) $this->input('phone')) === null) {
                $validator->errors()->add('phone', 'Please enter a valid phone number.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $phone = PhoneNormalizer::normalizePhone((string) $this->input('phone'));
            if ($phone !== null) {
                $this->merge(['phone' => $phone]);
            }
        }
    }
}
