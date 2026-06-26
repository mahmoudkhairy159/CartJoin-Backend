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
        'is_default_shipping',
        'is_default_billing',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'type' => UserAddressType::class,
        'is_default_shipping' => 'integer',
        'is_default_billing' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function setAsDefaultShipping(): void
    {
        static::where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_default_shipping' => 0]);

        $this->update(['is_default_shipping' => 1]);
    }

    public function setAsDefaultBilling(): void
    {
        static::where('user_id', $this->user_id)
            ->where('id', '!=', $this->id)
            ->update(['is_default_billing' => 0]);

        $this->update(['is_default_billing' => 1]);
    }
}
