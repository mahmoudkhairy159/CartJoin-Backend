<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\Tenant\CartRecovery;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RetryCartRecoveryRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited']];
    }
}
