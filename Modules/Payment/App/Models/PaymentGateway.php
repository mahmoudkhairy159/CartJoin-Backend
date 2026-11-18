<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Filters\PaymentGatewayFilter;
use Modules\Tenant\App\Models\Tenant;

class PaymentGateway extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'payment_gateways';

    protected $fillable = [
        'tenant_id',
        'provider',
        'label',
        'is_active',
        'config',
        'sort_order',
    ];

    protected $casts = [
        'provider' => IntegerEnumName::class.':'.PaymentGatewayProviderCode::class.','.PaymentGatewayProvider::class,
        'sort_order' => 'integer',
    ];

    /**
     * Encrypted config ? the raw value is never surfaced through an accessor.
     * Write-only: setConfigAttribute encrypts on the way in.
     * Decryption only through decryptConfig() for driver use.
     */
    protected $hidden = [
        'config',
    ];

    protected $appends = [
        'has_config',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PaymentGatewayFilter::class);
    }

    /**
     * Encrypt any config payload on write.
     */
    public function setConfigAttribute(mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['config'] = null;

            return;
        }

        $payload = is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
        $this->attributes['config'] = Crypt::encryptString($payload);
    }

    /**
     * Decrypt the stored config payload. Reserved for gateway driver
     * use only ? never invoked by a resource layer.
     */
    public function decryptConfig(): ?array
    {
        if (empty($this->attributes['config'])) {
            return null;
        }

        $decrypted = Crypt::decryptString($this->attributes['config']);

        $decoded = json_decode($decrypted, true);

        return is_array($decoded) ? $decoded : ['value' => $decrypted];
    }

    public function getHasConfigAttribute(): bool
    {
        return ! empty($this->attributes['config']);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
