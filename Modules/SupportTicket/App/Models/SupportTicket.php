<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Admin\App\Models\Admin;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Filters\SupportTicketFilter;
use Modules\Tenant\App\Models\Tenant;

class SupportTicket extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'support_tickets';

    protected $table = 'support_tickets';

    protected $appends = ['image_url'];

    protected $fillable = [
        'tenant_id',
        'subject',
        'description',
        'image',
        'creator_id',
        'creator_type',
        'assigned_id',
        'assigned_type',
        'status',
        'priority',
        'response',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'status' => SupportTicketStatus::class,
        'priority' => SupportTicketPriority::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SupportTicketFilter::class);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the admin who reviewed the ticket.
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public function creator(): MorphTo
    {
        return $this->morphTo();
    }

    public function assigned(): MorphTo
    {
        return $this->morphTo();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'ticket_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class, 'ticket_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(SupportTicketLink::class, 'ticket_id');
    }
}
