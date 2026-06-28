<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorAdminLoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $exists = DB::table('vendor_admins')
                        ->where('email', $value)
                        ->exists();

                    if (! $exists) {
                        $fail('The selected email is invalid.');
                    }
                },
            ],
            'password' => ['required'],
        ];
    }

    public function attributes(): array
    {
        return [
            'identity' => 'email',
        ];
    }
}
