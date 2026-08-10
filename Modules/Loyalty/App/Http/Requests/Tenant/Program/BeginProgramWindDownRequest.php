<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Program;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyOutstandingPointsDisposition;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class BeginProgramWindDownRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'outstanding_points_disposition' => [
                'required',
                'integer',
                Rule::enum(LoyaltyOutstandingPointsDisposition::class),
            ],
            'wind_down_ends_at' => [
                Rule::requiredIf(fn (): bool => in_array(
                    $this->integer('outstanding_points_disposition'),
                    [
                        LoyaltyOutstandingPointsDisposition::REDEEM_DURING_WIND_DOWN->value,
                        LoyaltyOutstandingPointsDisposition::EXPIRE_AT_PUBLISHED_DEADLINE->value,
                    ],
                    true,
                )),
                'nullable',
                'date',
                'after:now',
            ],
            'replacement_program' => [
                Rule::requiredIf(fn (): bool => $this->integer('outstanding_points_disposition')
                    === LoyaltyOutstandingPointsDisposition::MIGRATE_TO_REPLACEMENT_PROGRAM->value),
                'nullable',
                'uuid',
            ],
        ];
    }
}
