<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListCustomerSessionsRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('user-api') !== null;
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
