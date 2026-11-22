<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class MerchantOwnerSetup extends Model
{
    use BelongsToCurrentTenant;

    public const int NOT_REQUESTED = 1;

    public const int QUEUED = 2;

    public const int SENT = 3;

    public const int FAILED = 4;

    protected $guarded = [];

    protected $hidden = ['otp_hash'];

    protected $casts = [
        'delivery_status' => 'integer',
        'expires_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ];

    public function deliveryState(): string
    {
        return match (true) {
            $this->completed_at !== null => 'completed',
            $this->delivery_status === self::SENT => 'sent',
            $this->delivery_status === self::QUEUED => 'queued',
            $this->delivery_status === self::FAILED => 'failed',
            default => 'not_requested',
        };
    }
}
