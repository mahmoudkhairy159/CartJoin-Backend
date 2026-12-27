<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Platform;

use Modules\Auth\App\Http\Requests\User\ResetPasswordRequest;

final class GlobalCustomerResetRequest extends ResetPasswordRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'tenant_id' => ['prohibited']];
    }
}
