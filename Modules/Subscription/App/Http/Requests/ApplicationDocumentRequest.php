<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ApplicationDocumentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'hold' => ['hold' => ['required', 'boolean']],
            'requestDocument' => ['type' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/D']],
            'upload','listDocuments' => [
                'reference' => ['required', 'uuid'], 'phone' => ['required', 'string', 'regex:/^\+?\d{10,15}$/D'],
                'challenge_id' => ['required', 'uuid'], 'code' => ['required', 'digits:6'],
                ...($this->route()->getActionMethod() === 'upload' ? ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']] : []),
            ],
            default => [],
        };
    }
}
