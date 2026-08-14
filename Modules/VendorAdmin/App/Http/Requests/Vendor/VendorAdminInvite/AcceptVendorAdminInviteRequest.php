<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Support\VendorAdminPasswordRules;

/**
 * Public (unauthenticated) invite-acceptance endpoint. The recipient
 * verifies control of the address purely by possessing the emailed token and
 * chooses their own password — never supplied or seen by the inviting
 * manager.
 */
class AcceptVendorAdminInviteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'password' => VendorAdminPasswordRules::rules(required: true, confirmed: true),
        ];
    }
}
