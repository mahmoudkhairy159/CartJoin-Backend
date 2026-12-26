<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeatureReleaseRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;
use Modules\Settings\App\Enums\FeatureReleaseStatus as Status;
use Modules\Settings\App\Events\FeatureReleaseCompleted;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\FeatureReleaseRollout;
use Modules\Settings\App\Models\SettingRevisionHead;
use Modules\Settings\App\Support\ReleaseGateRegistry;
use Throwable;

final readonly class FeatureReleaseWorkflow implements FeatureReleaseWorkflowInterface
{
    private const MIN_STAGE_DWELL_MINUTES = 5;

    public function __construct(
        private FeatureReleaseRepositoryInterface $repository,
        private FeatureReleaseService $policies,
        private SettingRevisions $revisions,
    ) {}

    public function save(string $key, array $values, string $reason, int $revision, int $actor): bool
    {
        return $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($values, $reason, $actor): bool {
            $candidate = $this->policies->normalize($values);
            if ($candidate['enabled']) {
                $this->assertFresh($row, $candidate);
            }

            return $this->applyOrRequest($row, $head, $candidate, $reason, $actor);
        });
    }

    public function restore(string $key, int $entry, string $reason, int $revision, int $actor): bool
    {
        return $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($entry, $reason, $actor): bool {
            $candidate = $this->policies->beforeEntry($row, $entry);
            $this->policies->validateAudience($candidate);

            return $this->applyOrRequest($row, $head, $candidate, $reason, $actor);
        });
    }

    public function draft(string $key, ?int $id, array $stages, string $reason, int $revision, int $actor): void
    {
        $stages = $this->normalizeStages($stages);
        $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($id, $stages, $reason, $actor): void {
            $current = $this->policies->snapshot($row);
            $existing = $this->openRollout($row);
            abort_if($id === null && $existing !== null, 409, __('settings::feature_releases.rollout-open'));
            $rollout = $id === null ? null : $this->repository->rollout($row, $id);
            abort_if($rollout !== null && ($rollout->status !== Status::DRAFT || $existing?->id !== $id), 409, __('settings::feature_releases.invalid-transition'));
            $previous = $rollout === null ? null : $this->activity($rollout);
            $fields = [
                'status' => Status::DRAFT, 'requested_by' => $actor, 'reason' => $reason,
                'baseline_policy' => $current, 'approval_required' => $this->approvalRequired($current, $stages),
            ];
            if ($rollout === null) {
                $rollout = $this->repository->createRollout($row, $fields);
            } else {
                $this->repository->updateRollout($rollout, $fields);
            }
            $this->repository->replaceStages($rollout, $stages);
            $this->policies->commit($row, $head, $current, $current, $reason, [
                'from' => $previous, 'to' => $this->activity($rollout) + ['stages' => $stages],
            ]);
        });
    }

    public function transition(string $key, int $id, string $action, string $reason, int $revision, int $actor, bool $canApprove = false): void
    {
        $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($id, $action, $reason, $actor, $canApprove): void {
            $rollout = $this->repository->rollout($row, $id);
            $eligible = $action === 'rollback'
                ? $this->repository->latestRollout($row)?->id === $id && $rollout->status !== Status::ROLLED_BACK
                : $this->openRollout($row)?->id === $id;
            abort_unless($eligible, 409, __('settings::feature_releases.invalid-transition'));
            $current = $this->policies->snapshot($row);
            $previous = $this->activity($rollout);
            $candidate = $current;
            $announce = false;

            switch ($action) {
                case 'submit':
                case 'schedule':
                    $this->assertStatus($rollout, Status::DRAFT);
                    $stages = $this->repository->stages($rollout);
                    foreach ($stages as $stage) {
                        $this->assertFresh($row, $stage->policy, $stage->scheduled_at);
                    }
                    $required = $this->approvalRequired($current, $stages->all());
                    $changes = [
                        'status' => $required ? Status::PENDING_APPROVAL : Status::SCHEDULED,
                        'baseline_policy' => $current, 'requested_by' => $actor, 'approval_required' => $required,
                        'next_stage_at' => $required ? null : $stages->firstOrFail()->scheduled_at,
                    ];
                    break;

                case 'approve':
                    $this->assertStatus($rollout, Status::PENDING_APPROVAL);
                    $this->assertIndependentApprover($rollout, $actor, $canApprove);
                    $first = $this->repository->stages($rollout)->firstOrFail();
                    $this->assertFresh($row, $first->policy, $first->scheduled_at);
                    if ($rollout->immediate) {
                        $candidate = $first->policy;
                        $this->repository->markApplied($first, now());
                        $changes = ['status' => Status::COMPLETED, 'completed_at' => now(), 'approved_by' => $actor];
                        $announce = $candidate['completed'] && ! $current['completed'];
                    } else {
                        $changes = ['status' => Status::SCHEDULED, 'next_stage_at' => $first->scheduled_at, 'approved_by' => $actor];
                    }
                    break;

                case 'pause':
                    $this->assertStatus($rollout, Status::SCHEDULED, Status::ROLLING_OUT);
                    $changes = ['status' => Status::PAUSED];
                    break;

                case 'resume':
                    $this->assertStatus($rollout, Status::PAUSED);
                    $stages = $this->repository->stages($rollout);
                    $stage = $stages->whereNull('applied_at')->first();
                    $changes = [
                        'status' => $stages->whereNotNull('applied_at')->isNotEmpty() ? Status::ROLLING_OUT : Status::SCHEDULED,
                        'next_stage_at' => $stage === null ? null : ($rollout->next_stage_at ?? $stage->scheduled_at),
                        'last_error' => null, 'attempts' => 0,
                    ];
                    break;

                case 'advance':
                    $this->applyDueStage($row, $head, $rollout, $current, $reason, required: true);

                    return;

                case 'rollback':
                    if ($this->repository->stages($rollout)->whereNotNull('applied_at')->isNotEmpty()) {
                        $candidate = $rollout->baseline_policy;
                        $this->policies->validateAudience($candidate);
                        if ($this->policies->requiresApproval($current, $candidate)) {
                            $this->assertIndependentApprover($rollout, $actor, $canApprove);
                        }
                    }
                    $changes = ['status' => Status::ROLLED_BACK, 'next_stage_at' => null];
                    break;

                case 'complete':
                    $this->assertStatus($rollout, Status::ROLLING_OUT);
                    abort_if($this->repository->stages($rollout)->whereNull('applied_at')->isNotEmpty(), 409, __('settings::feature_releases.stages-unapplied'));
                    $this->assertIndependentApprover($rollout, $actor, $canApprove);
                    $candidate = $this->completedPolicy($row, $current);
                    $changes = ['status' => Status::COMPLETED, 'completed_at' => now(), 'approved_by' => $actor];
                    $announce = true;
                    break;

                default:
                    abort(404);
            }

            $this->repository->updateRollout($rollout, $changes + ['reason' => $reason]);
            $this->policies->commit($row, $head, $current, $candidate, $reason, [
                'from' => $previous, 'to' => $this->activity($rollout),
            ]);
            if ($announce) {
                $this->announceCompletion($row, $head, $rollout);
            }
        });
    }

    public function requestCompletion(string $key, string $reason, int $revision, int $actor): void
    {
        $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($reason, $actor): void {
            abort_if($this->openRollout($row) !== null, 409, __('settings::feature_releases.rollout-open'));
            $current = $this->policies->snapshot($row);
            abort_if($current['completed'], 409, __('settings::feature_releases.invalid-transition'));
            $this->createApproval($row, $head, $current, $this->completedPolicy($row, $current), $reason, $actor);
        });
    }

    public function emergencyDisable(string $key, string $reason, int $revision): void
    {
        $this->locked($key, $revision, function (FeatureRelease $row, SettingRevisionHead $head) use ($reason): void {
            $current = $this->policies->snapshot($row);
            $this->policies->commit($row, $head, $current, array_replace($current, [
                'enabled' => false, 'completed' => false, 'managed' => true,
            ]), $reason, $this->stopRollout($row, $reason));
        });
    }

    public function advanceDue(): void
    {
        foreach ($this->repository->dueRollouts() as $scheduled) {
            $key = $this->repository->keyForId((int) $scheduled->feature_release_id);
            if ($key === null || ReleaseGateRegistry::gates($key) === []) {
                continue;
            }
            $id = $scheduled->id;
            try {
                $this->locked($key, null, function (FeatureRelease $row, SettingRevisionHead $head) use ($id): void {
                    $rollout = $this->repository->rollout($row, $id);
                    $this->applyDueStage($row, $head, $rollout, $this->policies->snapshot($row), 'Scheduled release stage applied.');
                });
            } catch (Throwable $exception) {
                report($exception);
                $field = $exception instanceof ValidationException ? array_key_first($exception->errors()) : null;
                $code = match ($field) {
                    'expires_at' => 'stage_expired',
                    'tenant_ids', 'excluded_tenant_ids' => 'stage_audience_invalid',
                    'enabled' => 'deployment_off',
                    default => 'stage_application_failed',
                };
                try {
                    $this->recordFailure($key, $id, $scheduled->next_stage_at, $code);
                } catch (Throwable $recordingError) {
                    report($recordingError);
                }
            }
        }
    }

    private function recordFailure(string $key, int $id, \DateTimeInterface $attemptedAt, string $code): void
    {
        $this->locked($key, null, function (FeatureRelease $row, SettingRevisionHead $head) use ($id, $attemptedAt, $code): void {
            $rollout = $this->repository->rollout($row, $id);
            if (! $this->due($rollout) || ! $rollout->next_stage_at->equalTo($attemptedAt)) {
                return;
            }
            $previous = $this->activity($rollout);
            $attempts = $rollout->attempts + 1;
            $this->repository->updateRollout($rollout, [
                'status' => $attempts >= 5 ? Status::PAUSED : $rollout->status,
                'next_stage_at' => now()->addMinutes(min(30, 2 ** $attempts)),
                'attempts' => $attempts, 'last_error' => $code,
            ]);
            $policy = $this->policies->snapshot($row);
            $this->policies->commit($row, $head, $policy, $policy, 'Release stage failed. See application logs.', [
                'from' => $previous, 'to' => $this->activity($rollout),
            ]);
        });
    }

    private function applyOrRequest(FeatureRelease $row, SettingRevisionHead $head, array $candidate, string $reason, int $actor): bool
    {
        abort_if($candidate['enabled'] && $this->openRollout($row) !== null, 409, __('settings::feature_releases.rollout-open'));
        $current = $this->policies->snapshot($row);
        if ($this->policies->requiresApproval($current, $candidate)) {
            $this->createApproval($row, $head, $current, $candidate, $reason, $actor);

            return true;
        }
        $this->policies->commit($row, $head, $current, $candidate, $reason, $candidate['enabled'] ? null : $this->stopRollout($row, $reason));

        return false;
    }

    private function createApproval(FeatureRelease $row, SettingRevisionHead $head, array $current, array $candidate, string $reason, int $actor): void
    {
        $rollout = $this->repository->createRollout($row, [
            'status' => Status::PENDING_APPROVAL, 'requested_by' => $actor, 'reason' => $reason,
            'immediate' => true, 'approval_required' => true, 'baseline_policy' => $current,
        ]);
        $this->repository->replaceStages($rollout, [['position' => 1, 'scheduled_at' => now(), 'policy' => $candidate]]);
        $this->policies->commit($row, $head, $current, $current, $reason, [
            'from' => null, 'to' => $this->activity($rollout) + ['candidate' => $candidate],
        ]);
    }

    private function stopRollout(FeatureRelease $row, string $reason): ?array
    {
        $rollout = $this->openRollout($row);
        if ($rollout === null) {
            return null;
        }
        $previous = $this->activity($rollout);
        $this->repository->updateRollout($rollout, ['status' => Status::ROLLED_BACK, 'next_stage_at' => null, 'reason' => $reason]);

        return ['from' => $previous, 'to' => $this->activity($rollout)];
    }

    private function applyDueStage(FeatureRelease $row, SettingRevisionHead $head, FeatureReleaseRollout $rollout, array $current, string $reason, bool $required = false): void
    {
        if (! $this->due($rollout)) {
            abort_if($required, 409, __('settings::feature_releases.stage-not-due'));

            return;
        }

        $pending = $this->repository->stages($rollout)->whereNull('applied_at');
        $stage = $pending->firstOrFail();
        $this->assertFresh($row, $stage->policy, $stage->scheduled_at);
        $previous = $this->activity($rollout);
        $appliedAt = now();
        $this->repository->markApplied($stage, $appliedAt);
        $next = $pending->skip(1)->first();
        $nextAt = null;
        if ($next !== null) {
            $dwellSeconds = (int) $stage->scheduled_at->diffInSeconds($next->scheduled_at);
            $nextAt = $appliedAt->copy()->addSeconds($dwellSeconds)->max($next->scheduled_at);
        }
        $this->repository->updateRollout($rollout, [
            'status' => Status::ROLLING_OUT, 'next_stage_at' => $nextAt, 'attempts' => 0, 'last_error' => null,
        ]);
        $this->policies->commit($row, $head, $current, $stage->policy, $reason, [
            'from' => $previous, 'to' => $this->activity($rollout) + ['applied_stage' => $stage->position],
        ]);
    }

    private function locked(string $key, ?int $revision, callable $action): mixed
    {
        return DB::transaction(function () use ($key, $revision, $action): mixed {
            $head = $this->revisions->lock(FeatureReleaseService::revisionGroup($key), null, $revision);
            $row = $this->policies->requirePolicy($key);

            return $action($row, $head);
        }, 3);
    }

    private function normalizeStages(array $values): array
    {
        $stages = [];
        $previous = null;
        foreach ($values as $index => $input) {
            $schedule = Date::parse($input['scheduled_at'])->utc();
            if ($previous !== null && $schedule->lessThan($previous->copy()->addMinutes(self::MIN_STAGE_DWELL_MINUTES))) {
                throw ValidationException::withMessages(["stages.$index.scheduled_at" => __('settings::feature_releases.stage-dwell')]);
            }
            $policy = $this->policies->normalize($input);
            if ($policy['enabled'] && Date::parse($policy['expires_at'])->lte($schedule)) {
                throw ValidationException::withMessages(["stages.$index.expires_at" => __('settings::feature_releases.stage-expiry')]);
            }
            $stages[] = ['position' => $index + 1, 'scheduled_at' => $schedule->toIso8601String(), 'policy' => $policy];
            $previous = $schedule;
        }

        return $stages;
    }

    private function approvalRequired(array $baseline, array $stages): bool
    {
        foreach ($stages as $stage) {
            $policy = is_array($stage) ? $stage['policy'] : $stage->policy;
            if ($this->policies->requiresApproval($baseline, $policy)) {
                return true;
            }
            $baseline = $policy;
        }

        return false;
    }

    private function assertFresh(FeatureRelease $row, array $policy, ?\DateTimeInterface $scheduledAt = null): void
    {
        $this->policies->validateAudience($policy);
        if (! $policy['enabled']) {
            return;
        }
        if ($this->policies->deploymentOverride($row->key) === 'off') {
            throw ValidationException::withMessages(['enabled' => __('settings::feature_releases.deployment-off')]);
        }
        if ($this->policies->expired($policy) || ($policy['expires_at'] !== null && $scheduledAt !== null && Date::parse($policy['expires_at'])->lte($scheduledAt))) {
            throw ValidationException::withMessages(['expires_at' => __('settings::feature_releases.stage-expiry')]);
        }
    }

    private function completedPolicy(FeatureRelease $row, array $current): array
    {
        $this->assertFresh($row, $current);
        abort_if(! $current['enabled'] || $current['percentage'] !== 100 || $current['excluded_tenant_ids'] !== [], 409, __('settings::feature_releases.completion-cohort'));

        return array_replace($current, ['completed' => true, 'expires_at' => null, 'managed' => true]);
    }

    private function openRollout(FeatureRelease $row): ?FeatureReleaseRollout
    {
        $latest = $this->repository->latestRollout($row);

        return $latest === null || $latest->status->terminal() ? null : $latest;
    }

    private function assertStatus(FeatureReleaseRollout $rollout, Status ...$statuses): void
    {
        abort_unless(in_array($rollout->status, $statuses, true), 409, __('settings::feature_releases.invalid-transition'));
    }

    private function assertIndependentApprover(FeatureReleaseRollout $rollout, int $actor, bool $canApprove): void
    {
        abort_unless($canApprove && $actor !== $rollout->requested_by, 403, __('settings::feature_releases.independent-approval'));
    }

    private function due(FeatureReleaseRollout $rollout): bool
    {
        return in_array($rollout->status, [Status::SCHEDULED, Status::ROLLING_OUT], true)
            && $rollout->next_stage_at !== null && $rollout->next_stage_at->lte(now());
    }

    private function activity(FeatureReleaseRollout $rollout): array
    {
        return [
            'id' => $rollout->id, 'status' => $rollout->status->key(), 'requested_by' => $rollout->requested_by,
            'approved_by' => $rollout->approved_by, 'attempts' => $rollout->attempts ?? 0,
            'next_stage_at' => $rollout->next_stage_at?->toIso8601String(),
            'last_error' => $rollout->last_error,
        ];
    }

    private function announceCompletion(FeatureRelease $row, SettingRevisionHead $head, FeatureReleaseRollout $rollout): void
    {
        $event = new FeatureReleaseCompleted($row->key, $rollout->id, $head->revision);
        DB::afterCommit(static fn () => event($event));
    }
}
