<?php

namespace Modules\Core\App\Traits;

use Illuminate\Support\Facades\Auth;

trait TracksUserActionsTrait
{
    protected static function bootTracksUserActions()
    {
        static::creating(function ($model) {
            if (Auth::check()) {
                $model->createdBy()->associate(Auth::user());
                $model->updatedBy()->associate(Auth::user());
            }
        });

        static::updating(function ($model) {
            if (Auth::check()) {
                $model->updatedBy()->associate(Auth::user());
            }
        });
    }

    public function createdBy()
    {
        return $this->morphTo();
    }

    public function updatedBy()
    {
        return $this->morphTo();
    }

    protected static function boot()
    {
        parent::boot();

        static::bootTracksUserActions();
    }
}
