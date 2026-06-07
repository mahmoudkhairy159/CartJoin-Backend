<?php

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\App\Filters\ContactMessageFilter;
use Modules\User\App\Models\User;

class ContactMessage extends Model
{
    use HasFactory, Filterable;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'phone',
        'email',
        'status',
        'message',
        'feedback',
        'updated_by',
        'user_id'
    ];
    protected $casts = [];
    public function modelFilter()
    {
        return $this->provideFilter(ContactMessageFilter::class);
    }
    const STATUS_OPEN = 'open';
    const STATUS_ON_HOLD = 'on_hold';
    const STATUS_CLOSED = 'closed';

    static function getAvailableStatus()
    {
        return [
            self::STATUS_OPEN,
            self::STATUS_ON_HOLD,
            self::STATUS_CLOSED
        ];
    }

    /**
     * Get the user that owns the ContactMessage
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
