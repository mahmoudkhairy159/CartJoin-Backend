<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class ShoppingJourney extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['token_hash', 'actor_hash'];

    protected $casts = ['tenant_id' => 'integer', 'policy_version' => 'integer', 'actor_kind' => 'integer', 'is_test' => 'boolean', 'next_sequence' => 'integer', 'event_limit_reached_at' => 'immutable_datetime', 'test_marked_at' => 'immutable_datetime', 'admitted_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'context_invalidated_at' => 'immutable_datetime', 'observed_at' => 'immutable_datetime'];
}
