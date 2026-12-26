<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Vendor\App\Http\Requests\VendorListRequest;

final class ListVendorsRequest extends VendorListRequest
{
    use ApiResponseTrait;

    private int $tenantId;

    public function authorize(): bool
    {
        $tenantId = app(TenantContextInterface::class)->id();
        if ($tenantId === null) {
            throw new HttpResponseException($this->errorResponse([], __('vendor::app.admin.vendors.not-found'), 404));
        }

        $this->tenantId = $tenantId;

        return true;
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['search'] ?? null)) {
            $data['search'] = mb_substr(trim($data['search']), 0, 100);
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }
}
