<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class PreviewDuplicateCustomersRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'first_customer_id' => ['required', 'integer', 'min:1'],
            'second_customer_id' => ['required', 'integer', 'min:1', 'different:first_customer_id'],
        ];
    }
}
