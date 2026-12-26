<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Enums\UserAddressType;
use Modules\User\App\Filters\UserAddressFilter;

class UserAddress extends Model
{
    use BelongsToCurrentTenant;
    use Filterable;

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

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class)->where('is_active', 1);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class)->where('is_active', 1);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class)->where('is_active', 1);
    }

    /**
     * Apply the filter to the model.
     *
     * @return mixed
     */
    public function modelFilter()
    {
        return $this->provideFilter(UserAddressFilter::class);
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
        TenantCustomer::query()->where('tenant_id', $this->tenant_id)->where('user_id', $this->user_id)->update(['default_shipping_address_id' => $this->id]);
    }

    /**
     * Mark this address as the user's default for billing. See
     * {@see setAsDefaultShipping()} for why this only updates one column.
     */
    public function setAsDefaultBilling(): void
    {
        TenantCustomer::query()->where('tenant_id', $this->tenant_id)->where('user_id', $this->user_id)->update(['default_billing_address_id' => $this->id]);
    }
}
