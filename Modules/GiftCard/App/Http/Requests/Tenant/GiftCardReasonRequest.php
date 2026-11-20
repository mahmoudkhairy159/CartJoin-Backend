<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class GiftCardReasonRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
