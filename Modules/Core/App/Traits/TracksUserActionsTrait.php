<?php

declare(strict_types=1);

namespace Modules\Core\App\Traits;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

trait TracksUserActionsTrait
{
    /**
     * Tables already checked for the audit columns, keyed by table name.
     *
     * @var array<string, bool>
     */
    protected static array $tracksUserActionsSupport = [];

    /**
     * Eloquent boots a trait by calling boot{TraitBasename}() — for this trait
     * that is bootTracksUserActionsTrait(). Named bootTracksUserActions() it
     * was never called at all, so `created_by_*` / `updated_by_*` stayed null
     * on every model that uses this trait.
     */
    protected static function bootTracksUserActionsTrait()
    {
        static::creating(function ($model) {
            if (Auth::check() && static::tracksUserActions($model)) {
                $model->createdBy()->associate(Auth::user());
                $model->updatedBy()->associate(Auth::user());
            }
        });

        static::updating(function ($model) {
            if (Auth::check() && static::tracksUserActions($model)) {
                $model->updatedBy()->associate(Auth::user());
            }
        });
    }

    /**
     * Whether this model's table actually carries the audit columns.
     *
     * A few models use this trait over a table that never got them (product
     * attributes and attribute groups). Stamping there would fail the insert
     * outright, so the columns are checked once per table and the stamp is
     * skipped where they are absent.
     */
    protected static function tracksUserActions($model): bool
    {
        $table = $model->getTable();

        return static::$tracksUserActionsSupport[$table] ??= Schema::connection($model->getConnectionName())
            ->hasColumn($table, 'created_by_id');
    }

    public function createdBy()
    {
        return $this->morphTo();
    }

    public function updatedBy()
    {
        return $this->morphTo();
    }
}
