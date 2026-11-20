<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Exceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class GiftCardCaptureException extends ValidationException
{
    public function __construct(public readonly string $reason)
    {
        $file = $reason === 'capture_amount_mismatch' ? 'staff' : 'app';
        $validator = Validator::make([], []);
        $validator->errors()->add('gift_cards', __('giftcard::'.$file.'.'.$reason));
        parent::__construct($validator);
    }
}
