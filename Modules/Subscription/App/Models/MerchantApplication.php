<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Subscription\App\Enums\ApplicationStatus;

final class MerchantApplication extends Model
{
    protected $fillable = ['reference', 'idempotency_key', 'business_name', 'owner_name', 'phone', 'email', 'requested_mode', 'plan_id', 'status', 'tenant_id', 'reviewer_id', 'review_notes', 'reviewed_at'];

    protected $casts = ['status' => ApplicationStatus::class, 'reviewed_at' => 'datetime', 'requested_mode' => 'integer'];
}
