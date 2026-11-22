<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Storefront\App\Support\HomeConfigRules;

final class UpdateHomeDraftRequest extends StorefrontDesignRevisionRequest
{
    public function rules(): array
    {
        return parent::rules() + HomeConfigRules::forTenant(app(TenantContextInterface::class)->id(), required: true);
    }
}
