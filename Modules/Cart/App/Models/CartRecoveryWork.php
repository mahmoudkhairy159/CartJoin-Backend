<?php

declare(strict_types=1);

namespace Modules\Cart\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class CartRecoveryWork extends Model
{
    use BelongsToCurrentTenant;

    protected $table = 'cart_recovery_work';

    protected $guarded = ['id'];

    protected $casts = ['action_at' => 'immutable_datetime', 'available_at' => 'immutable_datetime', 'deadline_at' => 'immutable_datetime', 'accepted_test_at' => 'immutable_datetime', 'source_is_test' => 'boolean'];

    protected static function booted(): void
    {
        self::updating(function (self $work): void {
            foreach (['tenant_id', 'cart_id', 'user_id', 'action_revision', 'action_at', 'source_is_test', 'channel', 'cart_fingerprint', 'contact_fingerprint', 'consent_notice_version', 'deadline_at'] as $key) {
                if ($work->isDirty($key)) {
                    throw new \DomainException('Cart recovery source facts are immutable.');
                }
            }
        });
    }
}
