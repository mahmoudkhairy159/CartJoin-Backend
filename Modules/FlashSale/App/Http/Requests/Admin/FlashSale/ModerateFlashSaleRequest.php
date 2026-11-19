<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Admin\FlashSale;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ModerateFlashSaleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:end,cancel'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
