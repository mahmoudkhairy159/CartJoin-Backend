<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class FeatureReleaseRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $reason = ['reason' => ['required', 'string', 'max:500']];

        return match (true) {
            $this->routeIs('admin-api.feature-releases.preview') => [
                'tenant_id' => ['required', 'integer', 'min:1'],
                'candidate' => ['sometimes', 'array:enabled,percentage,tenant_ids,excluded_tenant_ids,owner,expires_at', 'required_array_keys:enabled,percentage,tenant_ids'],
            ] + $this->policyRules('candidate.', 'sometimes'),
            $this->routeIs('admin-api.feature-releases.rollouts.create', 'admin-api.feature-releases.rollouts.update') => $reason + [
                'stages' => ['required', 'array', 'list', 'min:1', 'max:20'],
                'stages.*' => ['required', 'array:enabled,percentage,tenant_ids,excluded_tenant_ids,owner,expires_at,scheduled_at', 'required_array_keys:enabled,percentage,tenant_ids,scheduled_at'],
                'stages.*.scheduled_at' => ['required', 'date'],
            ] + $this->policyRules('stages.*.', 'required'),
            $this->routeIs('admin-api.feature-releases.update') => $reason + $this->policyRules('', 'required'),
            default => $reason,
        };
    }

    private function policyRules(string $prefix, string $required): array
    {
        return [
            $prefix.'enabled' => [$required, 'boolean'],
            $prefix.'percentage' => [$required, 'integer', 'between:0,100'],
            $prefix.'tenant_ids' => [$prefix === '' ? 'present' : 'sometimes', 'array', 'list', 'max:1000'],
            $prefix.'tenant_ids.*' => ['integer', 'min:1'],
            $prefix.'excluded_tenant_ids' => ['sometimes', 'array', 'list', 'max:1000'],
            $prefix.'excluded_tenant_ids.*' => ['integer', 'min:1'],
            $prefix.'owner' => ['nullable', 'string', 'max:120'],
            $prefix.'expires_at' => ['nullable', 'date'],
        ];
    }
}
