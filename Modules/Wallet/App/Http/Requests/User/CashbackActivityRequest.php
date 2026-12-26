<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class CashbackActivityRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
