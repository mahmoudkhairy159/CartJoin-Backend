<?php

declare(strict_types=1);

namespace Modules\Auth\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\User\App\Enums\PreferredLanguageEnum;

final class CustomerVerificationChallenge extends Model
{
    protected $guarded = [];

    protected $hidden = ['destination', 'destination_hash', 'code_hash', 'user_id'];

    protected $casts = [
        'destination' => 'encrypted',
        'purpose' => 'integer',
        'locale' => PreferredLanguageEnum::class,
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'issued_at' => 'datetime',
        'delivery_started_at' => 'datetime',
        'delivered_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
