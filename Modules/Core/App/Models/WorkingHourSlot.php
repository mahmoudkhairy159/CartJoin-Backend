<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// use Modules\Core\Database\Factories\WorkingHourSlotFactory;

class WorkingHourSlot extends Model
{
    use HasFactory;

    protected $fillable = [
        'start_time',
        'end_time',
        'working_hour_id',
    ];

    protected $casts = [
        'start_time' => 'datetime:H:i:s',
        'end_time' => 'datetime:H:i:s',

    ];

    /**
     * Get the working hour that the slot belongs to
     *
     * @return BelongsTo
     */
    public function workingHour()
    {
        return $this->belongsTo(WorkingHour::class);
    }
}
