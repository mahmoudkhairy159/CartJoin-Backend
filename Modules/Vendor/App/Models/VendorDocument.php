<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;
use Modules\Vendor\App\Filters\VendorDocumentFilter;

class VendorDocument extends Model
{
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'vendor-documents';

    protected $table = 'vendor_documents';

    protected $fillable = [
        'vendor_id',
        'type',
        'path',
        'status',
        'expires_on',
    ];

    protected $casts = [
        'expires_on' => 'immutable_date',
        'type' => VendorDocumentType::class,
        'status' => VendorDocumentStatus::class,
    ];

    protected $appends = ['url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorDocumentFilter::class);
    }

    protected function getUrlAttribute()
    {
        return $this->path ? $this->getFileUrl($this->path, expirationMinutes: 5) : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < now('UTC')->toDateString();
    }

    public function expiresSoon(): bool
    {
        return $this->expires_on !== null && ! $this->isExpired()
            && $this->expires_on->toDateString() <= now('UTC')->addDays(30)->toDateString();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }
}
