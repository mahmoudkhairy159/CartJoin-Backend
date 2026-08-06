<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Requests;

class QuotaConfigRequest extends MediaRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'integer', 'min:1'],
            'quota_bytes' => ['required', 'integer', 'min:1'],
        ];
    }
}
