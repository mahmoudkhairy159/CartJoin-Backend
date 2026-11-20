<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class WalletCaseCommandRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $action = $this->route('action');
        $compensation = $action === 'compensation-request';

        return [
            'revision' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
            'note' => [in_array($action, ['verify', 'dismiss', 'compensation-request'], true) ? 'required' : 'nullable', 'string', 'max:2000'],
            'assigned_to' => ['sometimes', 'integer', 'min:1'],
            'amount' => [$compensation ? 'required' : 'prohibited', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'],
            'direction' => [$compensation ? 'required' : 'prohibited', 'integer', 'in:1,2'],
            'reason_code' => [$compensation ? 'required' : 'prohibited', 'string', 'max:64'],
        ];
    }
}
