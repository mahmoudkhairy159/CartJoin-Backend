<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility;
use Modules\SupportTicket\App\Filters\SupportTicketMessageFilter;
use Modules\Tenant\App\Models\Tenant;

class SupportTicketMessage extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'support_ticket_messages';

    protected $fillable = [
        'tenant_id',
        'ticket_id',
        'author_id',
        'author_type',
        'body',
        'visibility',
    ];

    protected $casts = [
        'visibility' => SupportTicketVisibility::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SupportTicketMessageFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }
}
