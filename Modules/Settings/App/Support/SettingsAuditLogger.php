<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Audit trail for settings writes (REQ-032-007).
 *
 * Two halves, per spec 032 research.md:
 *   - WHO changed a setting is persisted on the row itself, via the existing
 *     polymorphic `created_by`/`updated_by` columns populated by
 *     TracksUserActionsTrait. That is the durable, queryable half.
 *   - WHAT changed (old → new, per key) is emitted here as a structured log
 *     entry. Full old/new history STORAGE is deliberately deferred until
 *     Modules/AuditLog exists — building a settings-specific audit table now
 *     would create competing infrastructure to reconcile later. When AuditLog
 *     lands, this class dispatches to it and every caller is unaffected.
 *
 * Encrypted values must already be redacted by the caller before reaching
 * this class — it does not decrypt, and it does not re-check.
 */
class SettingsAuditLogger
{
    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function logWrite(string $scope, ?int $tenantId, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        Log::channel(config('logging.default'))->info('settings.write', [
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'actor' => $this->actorDescriptor(),
            'changes' => $changes,
        ]);
    }

    /**
     * The acting principal across all four JWT guards, in the same
     * `Type#id` shape used by the polymorphic actor columns.
     */
    protected function actorDescriptor(): ?string
    {
        foreach (['admin-api', 'tenant-api', 'vendor-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $user = Auth::guard($guard)->user();

                return class_basename($user).'#'.$user->getKey();
            }
        }

        return null;
    }
}
