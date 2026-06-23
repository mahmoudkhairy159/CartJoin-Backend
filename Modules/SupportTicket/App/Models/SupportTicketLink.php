<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\SupportTicket\App\Filters\SupportTicketLinkFilter;
use Modules\Tenant\App\Models\Tenant;

class SupportTicketLink extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'support_ticket_links';

    protected $fillable = [
        'tenant_id',
        'ticket_id',
        'linkable_id',
        'linkable_type',
        'relation',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(SupportTicketLinkFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }
}
