<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\Tenant\TenantPageRequest;

final class ListBostaRemittancesRequest extends TenantPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...$this->idRules('id')];
    }

    public function lineId(): ?int
    {
        $id = $this->validated('id');

        return $id === null ? null : (int) $id;
    }
}
