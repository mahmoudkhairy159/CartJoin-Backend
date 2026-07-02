<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\App\Models\Admin;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;
use Modules\ContactMessage\App\Filters\ContactMessageFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class ContactMessage extends Model
{
    use Filterable, HasFactory;

    protected $table = 'contact_messages';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'name',
        'email',
        'phone',
        'subject',
        'message',
        'status',
        'assigned_to_id',
        'ip_address',
        'feedback',
        'updated_by',
    ];

    protected $casts = [
        'status' => ContactMessageStatus::class,
    ];

    /********************************** Filterable ********************************************************/

    public function modelFilter()
    {
        return $this->provideFilter(ContactMessageFilter::class);
    }

    /********************************** End Filterable ****************************************************/

    /********************************** Relationships *****************************************************/

    /**
     * Get the tenant the message belongs to.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Get the user who submitted the message (if authenticated).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the admin assigned to handle the message.
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_to_id');
    }

    /**
     * Get the admin who last updated the message status.
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    /**
     * Get the replies for the message.
     */
    public function replies(): HasMany
    {
        return $this->hasMany(ContactMessageReply::class, 'contact_message_id');
    }

    /********************************** End Relationships *************************************************/
}
