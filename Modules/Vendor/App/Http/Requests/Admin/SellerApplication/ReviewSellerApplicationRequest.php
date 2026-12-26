<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\SellerApplication;

use Illuminate\Foundation\Http\FormRequest;

final class ReviewSellerApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
        ];
    }

    public function approved(): bool
    {
        return (bool) $this->validated('approve');
    }
}
