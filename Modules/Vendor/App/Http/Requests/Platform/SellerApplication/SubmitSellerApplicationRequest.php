<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Platform\SellerApplication;

use Illuminate\Foundation\Http\FormRequest;

final class SubmitSellerApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['required', 'regex:/^\+[1-9][0-9]{9,14}$/'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'name_en' => ['required', 'string', 'min:2', 'max:160'],
            'name_ar' => ['required', 'string', 'min:2', 'max:160'],
        ];
    }
}
