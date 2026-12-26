<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

trait RejectsModelWriteOnce
{
    /**
     * @param  class-string<Model>  $model
     * @param  'creating'|'updating'  $event
     */
    protected function rejectOnce(string $model, string $event, callable $write): void
    {
        $attempts = 0;
        $model::$event(static function () use (&$attempts): bool {
            return ++$attempts > 1;
        });

        try {
            $write();
        } catch (RuntimeException) {
            $this->assertSame(1, $attempts);

            return;
        }

        $this->fail("A refused {$model} write must roll back.");
    }
}
