<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Scopes\ActiveScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Currency\App\Models\Currency;

final class OrderDraft extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = [
        'tenant_id', 'user_id', 'tenant_admin_id', 'currency_id', 'invoice_id',
        'public_id', 'request_key', 'lines', 'expires_at', 'revoked_at', 'placed_at',
    ];

    protected $casts = [
        'lines' => 'array',
        'expires_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
        'placed_at' => 'immutable_datetime',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class)->withoutGlobalScope(ActiveScope::class);
    }

    public function reminder(): HasOne
    {
        return $this->hasOne(OrderDraftReminder::class);
    }

    public function isOpen(): bool
    {
        return $this->placed_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
