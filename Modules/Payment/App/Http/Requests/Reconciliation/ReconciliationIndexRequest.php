<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Reconciliation;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Reconciliation\ReconciliationState;

final class ReconciliationIndexRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $area = $this->route('area');
        $admin = $this->routeIs('admin-api.*');
        $kinds = array_filter(ReconciliationKind::cases(), fn (ReconciliationKind $kind): bool => $kind->area() === $area);

        return [
            'tenant_id' => $admin ? ['sometimes', 'integer', 'min:1'] : ['prohibited'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'payment_id' => $area === 'payment' ? ['sometimes', 'integer', 'min:1'] : ['prohibited'],
            'refund_id' => $area === 'refund' ? ['sometimes', 'integer', 'min:1'] : ['prohibited'],
            'state' => ['sometimes', Rule::in(array_map(fn (ReconciliationState $state): string => $state->wireName(), ReconciliationState::cases()))],
            'kind' => ['sometimes', Rule::in(array_map(fn (ReconciliationKind $kind): string => $kind->wireName(), $kinds))],
        ];
    }
}
