<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Order\App\Contracts\BuyerOrderChangeRequestServiceInterface;

final class ChangeRequestPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }

    protected function failedValidation(Validator $validator): void
    {
        // Preserve the scoped 404 on invalid pages without repeating lookups on valid reads.
        app(BuyerOrderChangeRequestServiceInterface::class)->assertStaffOrderVisible((int) $this->route('order'));

        parent::failedValidation($validator);
    }
}
