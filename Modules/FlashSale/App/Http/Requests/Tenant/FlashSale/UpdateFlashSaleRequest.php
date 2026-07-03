<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSale;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateFlashSaleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'array'],
            'name.*' => ['required_with:name', 'string', 'max:255'],
            'description' => ['sometimes', 'array'],
            'description.*' => ['nullable', 'string'],
            'slug' => ['sometimes', 'array'],
            'slug.*' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'],
        ];
    }
}
