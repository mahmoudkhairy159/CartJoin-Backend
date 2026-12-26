<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class ApplicationReviewRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'revision' => ['required', 'integer', 'min:1'],
        ];
    }

    public function revision(): ?int
    {
        $revision = $this->validated('revision');

        return $revision === null ? null : (int) $revision;
    }
}
