<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User\Cart;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateCartItemRequest extends BaseFormRequest
{
    public function rules(): array
    {
        // quantity = 0 is the explicit "remove via update" path.
        return [
            'quantity' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
