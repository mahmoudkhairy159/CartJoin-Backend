<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Admin\Settings;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class FeatureReleaseRequest extends BaseFormRequest
{
    public function rules(): array
    {
        if ($this->routeIs('admin-api.feature-releases.restore')) {
            return ['reason' => ['required', 'string', 'max:500']];
        }

        if ($this->routeIs('admin-api.feature-releases.preview')) {
            return [
                'tenant_id' => ['required', 'integer', 'min:1'],
                'candidate' => ['sometimes', 'array:enabled,percentage,tenant_ids,owner,expires_at', 'required_array_keys:enabled,percentage,tenant_ids'],
            ] + $this->policyRules('candidate.');
        }

        return [
            'reason' => ['required', 'string', 'max:500'],
        ] + $this->policyRules('');
    }

    private function policyRules(string $prefix): array
    {
        $requiresExpiry = $prefix === '' && $this->boolean('enabled');

        return [
            $prefix.'enabled' => [$prefix === '' ? 'required' : 'sometimes', 'boolean'],
            $prefix.'percentage' => [$prefix === '' ? 'required' : 'sometimes', 'integer', 'between:0,100'],
            $prefix.'tenant_ids' => [$prefix === '' ? 'present' : 'sometimes', 'array'],
            $prefix.'tenant_ids.*' => ['integer', 'min:1', 'distinct'],
            $prefix.'owner' => [Rule::requiredIf($requiresExpiry), 'nullable', 'string', 'max:120'],
            $prefix.'expires_at' => [Rule::requiredIf($requiresExpiry), 'nullable', 'date', ...($requiresExpiry ? ['after:now'] : [])],
        ];
    }
}
