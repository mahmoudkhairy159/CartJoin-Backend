<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Storefront\App\Support\HomeConfigRules;

/**
 * REQ-073-002 — a Tenant Admin writes their OWN home-page layout only.
 *
 * Validates the small, well-defined initial `home_config` schema (research R5):
 * an ordered list of sections, each with a `type` in the allowed set and the
 * references needed to compose it. `tenant_id` is never in this payload.
 */
class UpdateHomeConfigRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return HomeConfigRules::forTenant(app(TenantContextInterface::class)->id(), required: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedHomeConfig(): array
    {
        return $this->safe()['home_config'];
    }
}
