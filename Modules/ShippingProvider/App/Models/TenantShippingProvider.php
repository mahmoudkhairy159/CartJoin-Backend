<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Modules\ShippingProvider\App\Filters\TenantShippingProviderFilter;
use Modules\Tenant\App\Models\Tenant;

class TenantShippingProvider extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'tenant_shipping_providers';

    protected $fillable = [
        'tenant_id',
        'provider_id',
        'credentials',
        'is_active',
        'vendor_label_purchase_enabled',
    ];

    /**
     * No casts: is_active and vendor_label_purchase_enabled are
     * unsignedTinyInteger (0/1) flags read as plain ints — the project's
     * standing rule (never a 'boolean' cast on a tinyint flag column).
     */
    protected $casts = [];

    /**
     * Encrypted credentials accessor list — the raw value is never surfaced.
     * The attribute is write-only: setCredentialsAttribute encrypts on the
     * way in, no getCredentialsAttribute exposes it on the way out.
     */
    protected $hidden = [
        'credentials',
    ];

    protected $appends = [
        'has_credentials',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TenantShippingProviderFilter::class);
    }

    /**
     * Encrypt any array/string credentials payload on write (Principle I/III).
     */
    public function setCredentialsAttribute(mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['credentials'] = null;

            return;
        }

        $payload = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
        $this->attributes['credentials'] = Crypt::encryptString($payload);
    }

    /**
     * Decrypt the stored credentials payload. Reserved for carrier driver
     * use only — never invoked by a resource layer.
     */
    public function decryptCredentials(): ?array
    {
        if (empty($this->attributes['credentials'])) {
            return null;
        }

        $decrypted = Crypt::decryptString($this->attributes['credentials']);

        $decoded = json_decode($decrypted, true);

        return is_array($decoded) ? $decoded : ['value' => $decrypted];
    }

    public function getHasCredentialsAttribute(): bool
    {
        return ! empty($this->attributes['credentials']);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ShippingProvider::class, 'provider_id');
    }
}
