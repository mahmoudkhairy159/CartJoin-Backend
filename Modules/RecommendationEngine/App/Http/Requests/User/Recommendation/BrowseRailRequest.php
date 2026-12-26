<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Requests\User\Recommendation;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;

class BrowseRailRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return ['limit' => ['nullable', 'integer', 'min:1']];
    }

    public function limit(): ?int
    {
        $limit = $this->validated('limit');

        return $limit === null ? null : min(48, (int) $limit);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Product rails normally check this in the service. Invalid limits must not reveal a hidden product.
        $tenantId = app(TenantContextInterface::class)->id() ?? abort(404);
        if ($this->route('id') !== null) {
            abort_unless(app(RecommendationServiceInterface::class)->isPublicProduct((int) $this->route('id'), $tenantId), 404);
        }

        parent::failedValidation($validator);
    }
}
