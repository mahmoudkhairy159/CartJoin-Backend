<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\ProductImage;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/** Gallery uploads accept JPEG, PNG, WebP, GIF and BMP up to 5 MiB (5,120 KiB) each. */
final class UploadProductImageRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'image', 'max:5120'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }
}
