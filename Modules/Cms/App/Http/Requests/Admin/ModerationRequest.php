<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Platform pages retain Laravel's native validation response. */
class ModerationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:1000']];
    }

    public function reason(): ?string
    {
        return $this->validated('reason');
    }
}
