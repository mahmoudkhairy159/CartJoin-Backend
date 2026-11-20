<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class WalletCartCommand extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'user_id', 'idempotency_key', 'payload_hash', 'response', 'created_at'];

    protected $casts = ['response' => 'array', 'created_at' => 'immutable_datetime'];
}
