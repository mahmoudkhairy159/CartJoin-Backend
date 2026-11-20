<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\SettlementPayout\App\Enums\PayoutSandboxStatus;

final class PayoutSandboxAttempt extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'payout_id', 'reference', 'source_account', 'transfer_instrument',
        'verification_version', 'amount_minor', 'status', 'first_send_at', 'last_checked_at', 'provider_id', 'provider_sequence'];

    protected $casts = ['status' => PayoutSandboxStatus::class, 'amount_minor' => 'integer', 'provider_sequence' => 'integer',
        'first_send_at' => 'immutable_datetime', 'last_checked_at' => 'immutable_datetime'];
}
