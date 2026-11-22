<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface PlatformSettingServiceInterface
{
    /**
     * Every registered platform key merged with its persisted value.
     * Encrypted keys are returned masked — never in plaintext (REQ-032-008).
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array;

    /**
     * One key's typed value, or the registry default when unset.
     */
    public function get(string $key): string|bool|float|int|null;

    /**
     * Persist a set of updates and invalidate their cache entries.
     * Returns a per-key old/new diff for auditing (REQ-032-007).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function update(array $values, ?int $expectedRevision = null): array;

    /**
     * Provisioning defaults for a new tenant_settings row, resolved from the
     * `default_*` platform keys (REQ-032-003).
     *
     * @return array<string, mixed>
     */
    public function tenantDefaults(): array;
}
