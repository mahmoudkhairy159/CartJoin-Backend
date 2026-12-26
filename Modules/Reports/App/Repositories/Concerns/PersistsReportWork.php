<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Reports\App\Enums\CohortWorkStatus;
use RuntimeException;

trait PersistsReportWork
{
    /**
     * A model event can reject creation without throwing. Dispatch only work
     * that the worker can subsequently recover by its persisted ID.
     *
     * @template T of Model
     * @param T $work
     * @return T
     */
    private function persistedWork(Model $work): Model
    {
        if (! $work->exists) {
            throw new RuntimeException('Report work creation rejected.');
        }

        return $work;
    }

    /** The caller holds the queued row's lock and has checked its deadline. */
    private function startAttempt(Model $row): void
    {
        if (! $row->update(['status' => CohortWorkStatus::PROCESSING->value, 'attempts' => $row->attempts + 1])) {
            throw new RuntimeException('Report work claim rejected.');
        }
    }
}
