<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UploadStorefrontDesignAssetRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'asset' => ['required', 'in:logo_url,favicon_url,share_image_url'],
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:5120'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
