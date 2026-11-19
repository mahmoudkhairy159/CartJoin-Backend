<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Admin\Banner;

use Modules\Banner\App\Http\Requests\BannerRequest;

class StoreBannerRequest extends BannerRequest
{
    public function rules(): array
    {
        return parent::rules() + ['tenant_id' => ['required', 'exists:tenants,id']];
    }
}
