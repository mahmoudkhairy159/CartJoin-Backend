<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SaveContractCatalogRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $name = ['required', 'string', 'max:160'];
        $id = ['required', 'integer', 'min:1'];

        return ['tenant_id' => ['prohibited'], ...match ($this->route('kind')) {
            'companies' => ['name' => $name],
            'locations' => ['name' => $name, 'company_id' => $id],
            'channels' => ['name' => $name, 'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/iD']],
            'memberships' => ['user_id' => $id, 'location_id' => $id],
            'assortment' => ['product_id' => $id, ...self::assignments()],
            default => [],
        }];
    }

    public static function assignments(): array
    {
        $present = ['sometimes', 'nullable', 'integer', 'min:1'];

        return ['company_id' => $present, 'location_id' => $present, 'channel_id' => $present];
    }
}
