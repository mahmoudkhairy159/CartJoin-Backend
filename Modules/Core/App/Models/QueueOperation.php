<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Enums\QueueOperationStatus;

final class QueueOperation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['status' => QueueOperationStatus::class, 'attempts' => 'integer'];
}
