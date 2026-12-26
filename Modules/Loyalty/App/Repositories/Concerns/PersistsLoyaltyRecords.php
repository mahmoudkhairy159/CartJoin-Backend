<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

trait PersistsLoyaltyRecords
{
    /** A vetoed write must abort the enclosing ledger, hold or audit transaction. */
    private function persist(Model $record): void
    {
        if (! $record->save()) {
            throw new RuntimeException('Loyalty record could not be persisted.');
        }
    }
}
