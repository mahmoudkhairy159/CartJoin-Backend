<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests\Admin;

use Modules\Reports\App\Http\Requests\ReportPeriodRequest;

final class ReportRequest extends ReportPeriodRequest
{
    public function authorize(): bool
    {
        return $this->user('admin-api') !== null;
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        // Only an omitted selector means all stores. A second, conflicting
        // selector must never override the selection in the URL.
        $selectors = [];
        foreach ([$this->query->all(), $this->getInputSource()->all()] as $source) {
            foreach (['tenantId', 'tenant_id'] as $key) {
                if (array_key_exists($key, $source)) {
                    $value = $source[$key];
                    if (! is_string($value) && ! is_int($value)) {
                        return ['tenantId' => null] + $data;
                    }
                    $selectors[] = (string) $value;
                }
            }
        }
        if ($selectors !== []) {
            $data['tenantId'] = count(array_unique($selectors)) === 1 ? $selectors[0] : null;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tenantId' => ['sometimes', 'bail', 'required', 'integer', 'min:1', 'exists:tenants,id'],
        ];
    }

    public function tenantId(): ?int
    {
        $id = $this->validated('tenantId');

        return $id === null ? null : (int) $id;
    }
}
