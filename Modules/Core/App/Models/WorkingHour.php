<?php

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Core\App\Enums\WeekDay;

// use Modules\Core\Database\Factories\WorkingHourFactory;

class WorkingHour extends Model
{
    use HasFactory;
    protected $fillable = [
        'workable_type',
        'workable_id',
        'day',
        'is_open',
    ];

    protected $casts = [
        'day' => WeekDay::class,


    ];

    /**
     * Get the parent model that the working hour belongs to
     *
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo
     */
    public function workable()
    {
        return $this->morphTo();
    }

    /**
     * Get the slots associated with the working hour
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function slots()
    {
        return $this->hasMany(WorkingHourSlot::class);
    }
}