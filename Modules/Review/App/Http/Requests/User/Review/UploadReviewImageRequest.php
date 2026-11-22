<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UploadReviewImageRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['image' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']];
    }
}
