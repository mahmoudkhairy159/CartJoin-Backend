<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

class MarkAllAsReadRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
            // Constrained to the known recipient models: user_type reaches the
            // repository's polymorphic scoping, so an arbitrary string here
            // would let a caller probe for rows under any class name.
            'user_type' => [
                'required',
                'string',
                Rule::in([User::class, TenantAdmin::class, Admin::class, VendorAdmin::class]),
            ],
        ];
    }
}
