<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\App\Filters\ContactMessageReplyFilter;

class ContactMessageReply extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'contact_message_replies';

    protected $fillable = [
        'contact_message_id',
        'replier_id',
        'replier_type',
        'body',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ContactMessageReplyFilter::class);
    }

    public function contactMessage(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }

    public function replier(): MorphTo
    {
        return $this->morphTo();
    }
}
