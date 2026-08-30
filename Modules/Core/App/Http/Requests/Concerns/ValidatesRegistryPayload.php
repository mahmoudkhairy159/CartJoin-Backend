<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Modules\Core\App\Support\ConfigRegistry;

/**
 * Validation of a "bag of registered keys" PUT payload, shared by every
 * registry-backed settings endpoint.
 *
 * Four Form Requests were carrying their own copy of the same two rules —
 * Core's UpdateCoreConfigRequest and Settings' platform / admin-tenant /
 * tenant-tenant update requests — and the copies had already diverged (three
 * rejected an empty payload, one did not; the not-tenant-writable refusal
 * existed in only one of them). The rules are:
 *
 *   1. Each key present in the payload validates against the `validation`
 *      rules its registry declares for it.
 *   2. A key absent from the registry is a 422, never a silent drop. This
 *      matters because every repository behind these endpoints skips
 *      unregistered keys, so without the check a typo'd key returns 200 for a
 *      write that never happened.
 *
 * Consumers supply the registry path and the translation keys; the
 * module-specific extras (Settings' `tenant_writable` refusal, the
 * shipping-origin trio) hook in through validateRegistryKey() and the usual
 * withValidator() body.
 */
trait ValidatesRegistryPayload
{
    /**
     * Config path of the registry backing this request, e.g. `core_config` or
     * `settings_registry.platform`.
     */
    abstract protected function registryPath(): string;

    /**
     * Translation key for "this key is not registered", receiving `:key`.
     */
    abstract protected function registryUnknownKeyMessage(): string;

    /**
     * Translation key for "you sent nothing to update", or null to accept an
     * empty payload as a no-op.
     *
     * Core's config endpoint returns null here: it has always answered an
     * empty PUT with 200, and its admin client is integrated against that.
     */
    protected function registryEmptyPayloadMessage(): ?string
    {
        return null;
    }

    /**
     * Request keys that are not settings and must not be validated as such
     * (e.g. a `tenant_id` that is read from the route, never the body).
     *
     * @return array<int, string>
     */
    protected function registryIgnoredKeys(): array
    {
        return [];
    }

    /**
     * The payload, minus the non-setting keys.
     *
     * @return array<string, mixed>
     */
    protected function registryPayload(): array
    {
        return $this->except($this->registryIgnoredKeys());
    }

    /**
     * Whether this surface may WRITE a registered key. Returning false makes
     * the key produce no validation rules; pair it with a validateRegistryKey()
     * override that explains the refusal, so the caller gets a 422 rather than
     * an unvalidated pass-through.
     */
    protected function isRegistryKeyWritable(string $key): bool
    {
        return ConfigRegistry::has($this->registryPath(), $key);
    }

    /**
     * Per-key hook for surface-specific refusals, run only for keys that ARE
     * registered. Default: nothing further to check.
     */
    protected function validateRegistryKey(Validator $validator, string $key): void
    {
        // No additional per-key rules by default.
    }

    /**
     * Rules for every writable key present in the payload.
     *
     * @return array<string, array<int, string>>
     */
    protected function registryRules(): array
    {
        $rules = [];

        foreach (array_keys($this->registryPayload()) as $key) {
            $key = (string) $key;

            if ($this->isRegistryKeyWritable($key)) {
                $rules[$key] = ConfigRegistry::rules($this->registryPath(), $key);
            }
        }

        return $rules;
    }

    /**
     * Register the key-set checks. Call from withValidator()'s after() closure.
     */
    protected function validateRegistryPayload(Validator $validator): void
    {
        $payload = $this->registryPayload();
        $emptyMessage = $this->registryEmptyPayloadMessage();

        if ($payload === [] && $emptyMessage !== null) {
            $validator->errors()->add('settings', __($emptyMessage));

            return;
        }

        foreach (array_keys($payload) as $key) {
            $key = (string) $key;

            if (! ConfigRegistry::has($this->registryPath(), $key)) {
                $validator->errors()->add(
                    $key,
                    __($this->registryUnknownKeyMessage(), ['key' => $key])
                );

                continue;
            }

            $this->validateRegistryKey($validator, $key);
        }
    }
}
