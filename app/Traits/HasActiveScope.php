<?php

namespace App\Traits;

use App\Scopes\ActiveScope;

trait HasActiveScope
{
    protected static function bootHasActiveScope()
    {
        // Apply the active scope by default
        // The scope itself handles conditional logic based on the current guard
        static::addGlobalScope(new ActiveScope);
    }

    /**
     * Remove the active scope for admin requests
     */
    public static function withoutActiveScope()
    {
        return static::withoutGlobalScope(ActiveScope::class);
    }
}
