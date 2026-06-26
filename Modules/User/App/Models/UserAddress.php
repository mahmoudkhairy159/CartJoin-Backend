<?php

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Enums\UserAddressType;

class UserAddress extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'type',
        'label',
        'phone',
        'address',
        'latitude',
        'longitude',
        'city_id',
        'state_id',
        'country_id',
        'postal_code',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'type' => UserAddressType::class,
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Mark this address as the user's default for shipping.
     *
     * Defaults are stored as single pointer columns on the owning user
     * (`default_shipping_address_id` / `default_billing_address_id`), so making
     * this address the default is just updating that one column — there is no
     * need to clear flags on other rows, and the "exactly one default per user"
     * invariant is structural.
     */
    public function setAsDefaultShipping(): void
    {
        $this->user?->update(['default_shipping_address_id' => $this->id]);
    }

    /**
     * Mark this address as the user's default for billing. See
     * {@see setAsDefaultShipping()} for why this only updates one column.
     */
    public function setAsDefaultBilling(): void
    {
        $this->user?->update(['default_billing_address_id' => $this->id]);
    }
}
