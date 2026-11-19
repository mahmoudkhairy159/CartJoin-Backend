<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class MerchantBillingLifecycleInvoiceLink extends Model
{
    use BelongsToCurrentTenant;

    public $timestamps = false;

    protected $table = 'merchant_billing_lifecycle_invoice_links';

    protected $guarded = ['id'];

    protected $casts = ['is_test' => 'boolean', 'baseline_proven' => 'boolean', 'snapshot' => 'array'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Billing lifecycle evidence is immutable.'));
        self::deleting(fn () => throw new \LogicException('Billing lifecycle evidence is retained.'));
    }
}
