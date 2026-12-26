<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

trait ChecksDocumentWrites
{
    /**
     * A saving/creating/updating listener may return false without throwing.
     * Propagate the refusal so the owning transaction also rolls back.
     *
     * @template T of Model
     * @param  T  $model
     * @return T
     */
    private function persistDocument(Model $model): Model
    {
        if (! $model->save() || ! $model->exists) {
            throw new RuntimeException('Could not persist '.class_basename($model).'.');
        }

        return $model;
    }
}
