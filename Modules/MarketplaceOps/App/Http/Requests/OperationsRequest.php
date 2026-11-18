<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\MarketplaceOps\App\Enums\ServiceCaseResponseIntent;

final class OperationsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $common = ['tenant_id' => 'prohibited', 'actor_id' => 'prohibited', 'actor_type' => 'prohibited', 'status' => 'prohibited', 'revision' => 'prohibited'];
        $key = ['idempotency_key' => 'required|uuid|size:36'];
        $command = [...$key, 'expected_revision' => 'required|integer|min:1', 'message' => 'required|string|min:10|max:4000'];
        $rules = match ($this->route()?->getActionMethod()) {
            'publish' => [...$key, 'en' => 'required|array:title,body', 'ar' => 'required|array:title,body',
                'en.title' => 'required|string|min:5|max:120', 'ar.title' => 'required|string|min:5|max:120',
                'en.body' => 'required|string|min:20|max:12000', 'ar.body' => 'required|string|min:20|max:12000',
                'dispatch_hours' => 'nullable|integer|min:1|max:8760', 'required_document_types' => 'present|array|max:5',
                'required_document_types.*' => 'integer|between:1,5|distinct', 'required_expiry_types' => 'present|array|max:5', 'required_expiry_types.*' => 'integer|between:1,5|distinct'],
            'accept' => ['policy_id' => 'required|integer|min:1', 'policy_hash' => 'required|string|size:64|regex:/^[a-f0-9]{64}$/'],
            'store' => [...$key, 'vendor_id' => 'required|integer|min:1', 'kind' => 'required|integer|between:1,4', 'title' => 'required|string|min:5|max:160',
                'message' => 'required|string|min:10|max:4000', 'source_id' => 'nullable|integer|min:1', 'owner_id' => 'nullable|integer|min:1', 'due_at' => 'nullable|date'],
            'respond' => [...$command, 'intent' => ['required', 'integer', Rule::in(ServiceCaseResponseIntent::getValues())]],
            'review' => [...$command, 'outcome' => 'required|integer|in:3,4,5'],
            'assign' => [...$command, 'owner_id' => 'required|integer|min:1', 'due_at' => 'sometimes|nullable|date'],
            default => ['page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|between:1,100', 'before_id' => 'sometimes|integer|min:1',
                'vendor_id' => 'sometimes|integer|min:1', 'owner_id' => 'sometimes|integer|min:1', 'kind' => 'sometimes|integer|between:1,4',
                'case_status' => 'sometimes|integer|between:1,5', 'search' => 'sometimes|nullable|string|max:160'],
        };

        if ($this->isMethod('GET') && str_starts_with((string) $this->route()?->getName(), 'admin-api.')
            && in_array($this->route()?->getActionMethod(), ['index', 'summary', 'queue'], true)) {
            $rules['tenantId'] = 'sometimes|nullable|integer|min:1';
        } else {
            $common['tenantId'] = 'prohibited';
        }

        return [...$rules, ...$common];
    }

    public function validationData(): array
    {
        // Read filters are query parameters, never a second source of tenant identity from a request body.
        return $this->isMethod('GET') ? $this->query() : parent::validationData();
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
