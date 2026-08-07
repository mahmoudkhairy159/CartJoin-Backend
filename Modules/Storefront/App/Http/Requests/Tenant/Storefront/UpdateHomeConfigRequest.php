<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant\Storefront;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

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
        return [
            'home_config' => ['required', 'array'],
            'home_config.sections' => ['sometimes', 'array'],
            'home_config.sections.*.type' => ['required_with:home_config.sections', 'string', Rule::in([
                'banner_placement',
                'featured_category',
                'featured_products',
            ])],
            'home_config.sections.*.placement' => ['sometimes', 'string', 'max:100'],
            'home_config.sections.*.category_id' => ['sometimes', 'integer', 'min:1'],
            'home_config.sections.*.label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'home_config.sections.*.limit' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedHomeConfig(): array
    {
        return $this->safe()['home_config'];
    }
}
