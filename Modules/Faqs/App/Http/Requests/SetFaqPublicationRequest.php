<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SetFaqPublicationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['is_active' => ['required', 'in:0,1']];
    }
}
