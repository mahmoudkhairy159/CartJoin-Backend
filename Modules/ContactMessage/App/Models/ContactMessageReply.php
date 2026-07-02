<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ContactMessageReply extends Model
{
    protected $table = 'contact_message_replies';

    protected $fillable = [
        'contact_message_id',
        'replier_id',
        'replier_type',
        'body',
    ];

    /********************************** Relationships *****************************************************/

    /**
     * Get the contact message this reply belongs to.
     */
    public function contactMessage(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class, 'contact_message_id');
    }

    /**
     * Get the replier (polymorphic: Admin, Tenant admin, User, ...).
     */
    public function replier(): MorphTo
    {
        return $this->morphTo();
    }

    /********************************** End Relationships *************************************************/
}
