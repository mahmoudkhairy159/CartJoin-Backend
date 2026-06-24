<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\Tags;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTagRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('tags', 'name')->ignore(request('id'))],
            'is_active' => ['required', 'in:1,0'],
        ];
    }
}
