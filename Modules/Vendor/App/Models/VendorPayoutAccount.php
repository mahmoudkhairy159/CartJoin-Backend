<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Filters\VendorPayoutAccountFilter;

class VendorPayoutAccount extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'vendor_payout_accounts';

    protected $fillable = [
        'vendor_id',
        'tenant_id',
        'provider',
        'external_account_reference',
        'is_verified',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        // Payout destinations are sensitive (SEC-001): encrypted at rest via
        // Laravel's encrypted cast, transparently decrypted on read.
        'external_account_reference' => 'encrypted',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(VendorPayoutAccountFilter::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
