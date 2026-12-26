<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Models;

use Illuminate\Database\Eloquent\Model;

/** A spreadsheet queued exclusively by a platform administrator. */
abstract class PlatformSpreadsheetJob extends Model
{
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
