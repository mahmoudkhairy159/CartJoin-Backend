<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\SettingRevisionRepositoryInterface;
use Modules\Settings\App\Models\SettingRevisionHead;
use Modules\Settings\App\Support\SettingsRegistry;

final readonly class SettingRevisions implements SettingRevisionReadInterface
{
    public const HEADER = 'X-Settings-Revision';

    public function __construct(private SettingRevisionRepositoryInterface $repository, private AuditLogServiceInterface $audit) {}

    public static function expected(Request $request, bool $required = false): ?int
    {
        $header = $request->header(self::HEADER);
        if ($header === null && ! $required) {
            return null;
        }

        $revision = is_string($header) ? filter_var($header, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
        if ($revision === false) {
            $message = __('settings::app.revisions.invalid');

            throw new HttpResponseException(response()->json([
                'message' => $message, 'statusCode' => 422, 'success' => false,
                'errors' => ['revision' => [$message]],
            ], 422));
        }

        return $revision;
    }

    public function read(string $group, ?int $tenantId, callable $response): JsonResponse
    {
        // Keep the response and revision on the same DB snapshot. The shared
        // reference cache is intentionally bypassed within transactions.
        return DB::transaction(function () use ($group, $tenantId, $response): JsonResponse {
            $revision = $this->current($group, $tenantId);

            return $response()->header(self::HEADER, (string) $revision);
        });
    }

    public function current(string $group, ?int $tenantId): int
    {
        return $this->repository->head($group, $tenantId)?->revision ?? 0;
    }

    public function lock(string $group, ?int $tenantId, ?int $expected): SettingRevisionHead
    {
        $head = $this->repository->lock($group, $tenantId);
        if ($expected !== null && $head->revision !== $expected) {
            throw new HttpResponseException(response()->json([
                'message' => __('settings::app.revisions.conflict'), 'statusCode' => 409, 'success' => false,
                'errors' => ['code' => 'settings_revision_conflict'],
            ], 409)->header(self::HEADER, (string) $head->revision));
        }

        return $head;
    }

    /** Invalidate the other editor's revision within the caller's transaction. */
    public function advanceRelated(string $group, int $tenantId): void
    {
        $this->repository->advance($this->repository->lock($group, $tenantId));
    }

    public function record(SettingRevisionHead $head, array $changes, array $redactedKeys = [], ?string $reason = null): void
    {
        if ($changes === [] && $redactedKeys === []) {
            return;
        }

        $this->repository->advance($head);
        $actor = Auth::user();

        $this->audit->recordTransactional($head->tenant_id, 'settings.revised', $head, [
            'revision' => $head->revision,
            'changes' => $changes,
            'redacted_keys' => $redactedKeys,
        ] + ($reason === null ? [] : ['reason' => $reason]), $actor instanceof Model ? $actor : null);
    }

    public function history(string $group, ?int $tenantId, bool $tenantStaff = false): array
    {
        $head = $this->repository->head($group, $tenantId);
        if ($head === null) {
            return [];
        }

        return $this->repository->history($head)->limit(50)->get()->map(function (AuditLog $entry) use ($group, $tenantStaff): array {
            $changes = $this->permittedChanges($entry, $group, $tenantStaff);

            return [
                'id' => $entry->id,
                'revision' => $entry->properties->get('revision'),
                'actor_type' => $entry->causer_type ? class_basename($entry->causer_type) : null,
                'actor_id' => $entry->causer_id,
                'changed_at' => $entry->created_at?->toIso8601String(),
                'changes' => $changes,
                'redacted_keys' => $entry->properties->get('redacted_keys', []),
                'restorable' => $changes !== [],
            ] + ($entry->properties->has('reason') ? ['reason' => $entry->properties->get('reason')] : []);
        })->all();
    }

    public function previousValues(string $group, ?int $tenantId, int $id, bool $tenantStaff): array
    {
        $head = $this->repository->head($group, $tenantId);
        abort_if($head === null, 404);
        $entry = $this->repository->history($head)->whereKey($id)->firstOrFail();

        return array_map(static fn (array $change): mixed => $change['old'], $this->permittedChanges($entry, $group, $tenantStaff));
    }

    private function permittedChanges(AuditLog $entry, string $group, bool $tenantStaff): array
    {
        $changes = $entry->properties->get('changes', []);
        if ($group === 'tenant' && $tenantStaff) {
            return array_filter($changes, SettingsRegistry::isTenantWritable(...), ARRAY_FILTER_USE_KEY);
        }

        return $changes;
    }
}
