<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Reconciliation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReconciliationCommandRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $evidence = $this->route('action') === 'submit-evidence';

        return [
            'tenant_id' => ['prohibited'],
            'owner_id' => ['prohibited'],
            'request_key' => ['required', 'uuid'],
            'revision' => ['required', 'integer', 'min:1'],
            'event_id' => $evidence ? ['required_without:reference', 'nullable', 'integer', 'min:1'] : ['prohibited'],
            'reference' => $evidence ? ['required_without:event_id', 'nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/D'] : ['prohibited'],
        ];
    }
}
