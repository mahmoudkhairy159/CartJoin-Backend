<?php

namespace Modules\Vehicle\App\Traits;

use Modules\Vehicle\App\Models\Scopes\ActiveScope;

trait HasActiveScope
{
    protected static function bootHasActiveScope()
    {
        if (! request()->is('admin/*')) {
            static::addGlobalScope(new ActiveScope);
        }
    }
}
