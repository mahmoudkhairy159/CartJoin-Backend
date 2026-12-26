<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class SnapshotScopeRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        if ($this->guard() !== 'admin-api') {
            abort_unless(app(TenantContextInterface::class)->id() > 0, 404);
        }

        return true;
    }

    public function rules(): array
    {
        $rules = ['tenant_id' => ['prohibited']];
        if ($this->guard() === 'admin-api') {
            $rules['tenantId'] = ['sometimes', 'bail', 'required', 'integer', 'min:1', 'regex:/^[0-9]+$/D'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->request->has('tenantId') || $this->json()->has('tenantId')) {
                $key = $this->route('funnel_guard') ? 'funnel' : 'operations';
                $validator->errors()->add('tenantId', __('reports::app.'.$key.'.query-scope-only'));
            }
        }];
    }

    /** @return array{?int, ?int, string} */
    public function scope(): array
    {
        $guard = $this->guard();
        if ($guard === 'admin-api') {
            $tenant = $this->validated('tenantId');

            return [$tenant === null ? null : (int) $tenant, null, $guard];
        }

        return [
            app(TenantContextInterface::class)->id(),
            $guard === 'vendor-api' ? (int) $this->user($guard)->vendor_id : null,
            $guard,
        ];
    }

    public function period(): array
    {
        return $this->safe()->except(['tenantId', 'tenant_id']);
    }

    private function guard(): string
    {
        return $this->route('operations_guard') ?? $this->route('funnel_guard')
            ?? $this->route('cohort_guard') ?? $this->route('lifecycle_guard');
    }
}
