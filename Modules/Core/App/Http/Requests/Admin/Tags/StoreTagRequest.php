<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\Tags;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreTagRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:tags,name'],
            'is_active' => ['required', 'in:1,0'],
        ];
    }
}
