<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Carbon\CarbonImmutable;

final class PublishPriceListDraftRequest extends VersionRevisionRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'activates_at' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})$/D'],
        ];
    }

    public function activation(): ?CarbonImmutable
    {
        $value = $this->validated('activates_at');

        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
