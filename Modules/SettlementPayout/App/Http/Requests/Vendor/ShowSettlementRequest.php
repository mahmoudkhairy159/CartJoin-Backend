<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Requests\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;

final class ShowSettlementRequest extends ListQueryRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        $value = $data['include_lines'] ?? null;
        if (is_string($value) && $value !== '') {
            $data['include_lines'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $data;
    }

    public function rules(): array
    {
        return ['include_lines' => ['sometimes', 'boolean']];
    }

    protected function failedValidation(Validator $validator): void
    {
        // Preserve the same approved workspace and vendor scope on errors,
        // without loading statement lines or querying twice on success.
        $found = $this->container->make(SettlementPayoutServiceInterface::class)->findSettlementForVendor(
            (int) $this->container->make(TenantContextInterface::class)->id(),
            (int) $this->user('vendor-api')->vendor_id,
            (int) $this->route('settlement'),
        );
        abort_if($found === null, 404, __('settlementpayout::app.errors.settlement-not-found'));

        parent::failedValidation($validator);
    }
}
