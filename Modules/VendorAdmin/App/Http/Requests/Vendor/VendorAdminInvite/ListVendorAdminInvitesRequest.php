<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListVendorAdminInvitesRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();

        // An older dashboard serialized absent page, search and status as strings.
        // A standalone literal search for "undefined" must still work.
        if (($data['status'] ?? null) === 'undefined' || ($data['page'] ?? null) === 'undefined') {
            foreach (['status', 'page', 'search'] as $key) {
                if (($data[$key] ?? null) === 'undefined') {
                    unset($data[$key]);
                }
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('roleId'),
            'status' => ['nullable', 'string', Rule::in(['accepted', 'revoked', 'expired', 'pending'])],
        ];
    }
}
