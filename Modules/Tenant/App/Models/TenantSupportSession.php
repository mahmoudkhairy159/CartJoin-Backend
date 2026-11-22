<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class TenantSupportSession extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'admin_id', 'public_id', 'admin_token_version', 'reason', 'expires_at', 'revoked_at'];

    protected $casts = ['tenant_id' => 'integer', 'admin_id' => 'integer', 'admin_token_version' => 'integer',
        'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
}
