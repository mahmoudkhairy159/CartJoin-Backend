<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use Modules\Core\App\Constants\PresignedUploadConstants;

class CmsPageMediaRequest extends CmsPageRevisionRequest
{
    public function rules(): array
    {
        $rules = parent::rules() + [
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alt_text_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alt_text_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0'],
            'is_social' => ['sometimes', 'boolean'],
        ];
        if ($this->isMethod('POST')) {
            $rules['file'] = ['required_without:upload_session_id', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.(PresignedUploadConstants::MAX_FILE_SIZE_BYTES / 1024)];
            $rules['upload_session_id'] = ['required_without:file', 'prohibits:file', 'integer', 'min:1'];
        }

        return $rules;
    }
}
