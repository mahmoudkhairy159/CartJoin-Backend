<?php

namespace Modules\Vehicle\App\Http\Requests\Admin\SpecialOption;

use Illuminate\Foundation\Http\FormRequest;

class SpecialOptionReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'options' => 'required|array',
            'options.*.id' => 'required|integer|exists:special_options,id',
            'options.*.order' => 'required|integer|min:0',
        ];
    }
}

