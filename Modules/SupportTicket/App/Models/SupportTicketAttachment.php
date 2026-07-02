<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility;
use Modules\SupportTicket\App\Filters\SupportTicketAttachmentFilter;
use Modules\Tenant\App\Models\Tenant;

class SupportTicketAttachment extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'support-ticket-attachments';

    protected $table = 'support_ticket_attachments';

    protected $fillable = [
        'tenant_id',
        'ticket_id',
        'support_ticket_message_id',
        'disk',
        'path',
        'file_name',
        'mime_type',
        'size',
        'visibility',
    ];

    protected $casts = [
        'size' => 'integer',
        'visibility' => SupportTicketVisibility::class,
    ];

    protected $appends = ['url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(SupportTicketAttachmentFilter::class);
    }

    protected function getUrlAttribute()
    {
        return $this->path ? $this->getFileUrl($this->path) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }
}
