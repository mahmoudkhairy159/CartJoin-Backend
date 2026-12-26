<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Admin\GiftCard;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class PlatformReportRequest extends BaseGiftCardRequest
{
    public function validationData(): array
    {
        // Only the optional Admin report filter (spec 080) can narrow this scope.
        return $this->query();
    }

    public function rules(): array
    {
        return ['tenantId' => ['nullable', 'integer', 'exists:tenants,id']];
    }

    public function tenantFilter(): ?int
    {
        $tenantId = $this->validated('tenantId');

        return $tenantId === null ? null : (int) $tenantId;
    }
}
