<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\User\App\Models\User;

class GuestShoppingSession extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'user_id', 'token_hash', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected $casts = ['expires_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
