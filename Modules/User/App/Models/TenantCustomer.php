<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Store-private relationship, not an additional credential-bearing account. */
final class TenantCustomer extends Model
{
    use BelongsToCurrentTenant;

    protected $attributes = ['is_active' => 1, 'blocked' => 0];

    protected $fillable = ['tenant_id', 'user_id', 'is_active', 'blocked'];

    protected $casts = ['is_active' => 'integer', 'blocked' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
