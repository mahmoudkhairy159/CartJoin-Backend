<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantAdminNotificationSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'app_updates' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'app_updates.required' => 'App updates setting is required',
            'app_updates.boolean' => 'App updates must be true or false',
        ];
    }
}
