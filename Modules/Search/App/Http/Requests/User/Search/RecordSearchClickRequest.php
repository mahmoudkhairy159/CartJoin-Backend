<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Requests\User\Search;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RecordSearchClickRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['proof' => ['required', 'string', 'max:4096'], 'product_id' => ['required', 'integer', 'min:1']];
    }
}
