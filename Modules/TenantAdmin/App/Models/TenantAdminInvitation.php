<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class TenantAdminInvitation extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'role_id', 'invited_by_id', 'accepted_by_id', 'name',
        'email', 'phone', 'token_hash', 'expires_at', 'accepted_at', 'revoked_at', 'branch_ids',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'branch_ids' => 'array',
        'expires_at' => 'immutable_datetime',
        'accepted_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }
}
