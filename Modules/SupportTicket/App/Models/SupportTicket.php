<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Enums\SupportTicketTopic;
use Modules\SupportTicket\App\Filters\SupportTicketFilter;
use Modules\Tenant\App\Models\Tenant;

class SupportTicket extends Model
{
    use Filterable, HasFactory;

    public const FILES_DIRECTORY = 'support_tickets';

    public const SORTABLE_COLUMNS = ['id', 'subject', 'status', 'priority', 'created_at', 'updated_at', 'resolution_due_at'];

    protected $table = 'support_tickets';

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
        'reviewed_by_type',
        'reviewed_at',
        'topic',
        'order_id',
        'parent_ticket_id',
        'version',
        'idempotency_key',
        'submission_hash',
        'first_response_due_at',
        'resolution_due_at',
        'first_responded_at',
        'resolved_at',
        'closed_at',
        'escalated_at',
        'first_response_breached_at',
        'resolution_breached_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'version' => 'integer',
        'first_response_due_at' => 'datetime',
        'resolution_due_at' => 'datetime',
        'first_responded_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'escalated_at' => 'datetime',
        'first_response_breached_at' => 'datetime',
        'resolution_breached_at' => 'datetime',
        'status' => SupportTicketStatus::class,
        'priority' => SupportTicketPriority::class,
        'topic' => SupportTicketTopic::class,
    ];

    protected $hidden = ['image', 'idempotency_key', 'submission_hash'];

    public function modelFilter(): string
    {
        return $this->provideFilter(SupportTicketFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * The guard-specific actor who last changed the public response or status.
     */
    public function reviewedBy(): MorphTo
    {
        return $this->morphTo('reviewedBy', 'reviewed_by_type', 'reviewed_by');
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

    public function activities(): HasMany
    {
        return $this->hasMany(SupportTicketActivity::class, 'ticket_id');
    }
}
