<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Enums\QueueOperationStatus;

final class ListQueueOperationsRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'queue' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9._:-]{1,128}\z/D'],
            'status' => ['nullable', 'string', Rule::in(array_map(
                static fn (QueueOperationStatus $status): string => $status->wireName(),
                QueueOperationStatus::cases(),
            ))],
        ];
    }
}
