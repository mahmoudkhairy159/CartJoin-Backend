<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class DecideGiftCardChargebackRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:confirm,dismiss'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
