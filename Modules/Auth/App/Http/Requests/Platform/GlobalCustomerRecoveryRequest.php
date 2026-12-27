<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use Modules\Auth\App\Http\Requests\User\ForgotPasswordRequest;

final class GlobalCustomerRecoveryRequest extends ForgotPasswordRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'tenant_id' => ['prohibited']];
    }
}
