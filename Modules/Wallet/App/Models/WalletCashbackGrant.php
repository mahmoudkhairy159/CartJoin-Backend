<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Currency\App\Models\Currency;
use Modules\Wallet\App\Enums\WalletCashbackStatus;

final class WalletCashbackGrant extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'policy_id', 'order_id', 'currency_id', 'user_id', 'basis_points',
        'status', 'expected_amount', 'posted_amount', 'posting_version'];

    protected $casts = ['status' => WalletCashbackStatus::class, 'expected_amount' => 'decimal:2', 'posted_amount' => 'decimal:2'];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
