<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests\Tenant\Commission;

use Illuminate\Foundation\Http\FormRequest;

final class CaptureCommissionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function orderId(): int
    {
        return (int) $this->validated('order_id');
    }
}
