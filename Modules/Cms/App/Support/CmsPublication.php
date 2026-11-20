<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;

final readonly class CmsPublication
{
    public function __construct(private AuditLogServiceInterface $audit) {}

    public function generation(int $tenantId): int
    {
        return (int) DB::table('cms_publication_generations')
            ->where('tenant_id', $tenantId)
            ->useWritePdo()
            ->value('generation');
    }

    public function assertNotHeld(Model $subject): void
    {
        if ($subject->getAttribute('moderation_held_at') !== null) {
            throw ValidationException::withMessages(['status' => __('cms::app.publication.held')]);
        }
    }

    /**
     * Call from the content write transaction. Older in-flight reads can fill
     * their original cache key, but new readers will see the committed generation.
     */
    public function changed(Model $subject, string $event, array $properties = [], ?Model $actor = null, bool $invalidate = true): void
    {
        if ($invalidate) {
            $tenantId = (int) $subject->getAttribute('tenant_id');
            DB::table('cms_publication_generations')->insertOrIgnore(['tenant_id' => $tenantId]);
            DB::table('cms_publication_generations')->where('tenant_id', $tenantId)->increment('generation');
        }

        $actor ??= Auth::user();
        DB::afterCommit(fn () => $this->audit->record(
            'cms.'.$event,
            $subject,
            $properties,
            $actor instanceof Model ? $actor : null,
        ));
    }

    public function hold(Model $subject, ?string $reason = null): void
    {
        DB::transaction(function () use ($subject, $reason): void {
            $record = $this->lock($subject);
            if ($record->getAttribute('moderation_held_at') !== null && $reason === null) {
                return;
            }

            $record->forceFill([
                'moderation_held_at' => $record->getAttribute('moderation_held_at') ?? now(),
                'moderation_reason' => $reason ?? $record->getAttribute('moderation_reason'),
            ]);
            if ($record instanceof CmsPage) {
                $record->status = CmsPageStatus::ARCHIVED;
            } else {
                $record->is_active = 0;
            }
            $record->save();
            $this->changed($record, 'moderated', ['reason' => $record->getAttribute('moderation_reason')]);
        }, attempts: 3);
    }

    public function release(Model $subject, ?string $reason = null): void
    {
        DB::transaction(function () use ($subject, $reason): void {
            $record = $this->lock($subject);
            $heldReason = $record->getAttribute('moderation_reason');
            if ($record->getAttribute('moderation_held_at') === null) {
                return;
            }

            $record->forceFill(['moderation_held_at' => null, 'moderation_reason' => null])->save();
            $this->changed($record, 'moderation-released', ['reason' => $reason, 'hold_reason' => $heldReason]);
        }, attempts: 3);
    }

    private function lock(Model $subject): Model
    {
        return $subject->newQueryWithoutScopes()
            ->where('tenant_id', $subject->getAttribute('tenant_id'))
            ->whereKey($subject->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }
}
