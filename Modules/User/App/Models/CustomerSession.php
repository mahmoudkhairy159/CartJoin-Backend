<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Modules\User\App\Enums\CustomerSessionSurface;

final class CustomerSession extends Model
{
    use MassPrunable;

    protected $fillable = ['user_id', 'session_hash', 'surface', 'token_version', 'expires_at', 'revoked_at'];

    protected $hidden = ['session_hash', 'token_version'];

    protected $casts = [
        'surface' => CustomerSessionSurface::class,
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'token_version' => 'integer',
    ];

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }
}
