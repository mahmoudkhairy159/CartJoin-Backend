<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use Illuminate\Database\Eloquent\Model;

/** Global intake precedes vendor creation and membership in any tenant. */
final class SellerApplication extends Model
{
    protected $hidden = ['password_hash', 'challenge_hash'];
}
