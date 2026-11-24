<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SaveFaqHelpfulnessRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['helpful' => ['required', 'in:0,1']];
    }
}
