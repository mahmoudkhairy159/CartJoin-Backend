<?php

namespace Modules\Core\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Core\App\Filters\SupportTicketFilter;
use Modules\Core\App\Traits\TracksUserActionsTrait;

class SupportTicket extends Model
{
    use Filterable, HasFactory, TracksUserActionsTrait, UploadFileTrait;

    public const FILES_DIRECTORY = 'support_tickets';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    protected $fillable = [
        'description',
        'image',
        'status',
        'created_by_type',
        'created_by_id',
        'response',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'status' => SupportTicketStatus::class,
        'reviewed_at' => 'datetime',


    ];

    public function reviewedBy()
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public function creator()
    {
        return $this->morphTo('created_by');
    }

    public function modelFilter()
    {
        return $this->provideFilter(SupportTicketFilter::class);
    }
}
