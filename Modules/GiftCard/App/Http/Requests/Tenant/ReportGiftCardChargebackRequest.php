<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class ReportGiftCardChargebackRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'evidence_reference' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
