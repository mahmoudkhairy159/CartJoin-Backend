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
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'vendor_id' => 'integer',
        'destination_revision' => 'integer',
        'verified_at' => 'immutable_datetime',
        // Payout destinations are sensitive (SEC-001): encrypted at rest via
        // Laravel's encrypted cast, transparently decrypted on read.
        'external_account_reference' => 'encrypted',
    ];

    public function getIsVerifiedAttribute(mixed $value): bool
    {
        return (bool) $value && $this->verification_version !== null && $this->verified_at !== null;
    }

    public function hasCurrentVerification(): bool
    {
        return $this->is_verified;
    }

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
