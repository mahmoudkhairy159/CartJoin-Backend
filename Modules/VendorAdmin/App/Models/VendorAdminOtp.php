<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorAdminOtp extends Model
{
    use HasFactory;

    protected $table = 'vendor_admin_otps';

    protected $fillable = [
        'vendor_admin_id',
        'otp',
        'type',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function vendorAdmin(): BelongsTo
    {
        return $this->belongsTo(VendorAdmin::class, 'vendor_admin_id');
    }
}
