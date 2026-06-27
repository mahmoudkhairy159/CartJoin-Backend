<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Filters\VendorAdminInviteFilter;

class VendorAdminInvite extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'vendor_admin_invites';

    protected $fillable = [
        'vendor_id',
        'email',
        'role_id',
        'token_hash',
        'expires_at',
        'accepted_at',
        'invited_by_id',
        'invited_by_type',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorAdminInviteFilter::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function invitedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
