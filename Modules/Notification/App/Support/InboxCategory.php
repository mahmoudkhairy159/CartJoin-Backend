<?php

declare(strict_types=1);

namespace Modules\Notification\App\Support;

use Illuminate\Database\Eloquent\Builder;
use Modules\Notification\App\Models\Notification;

final class InboxCategory
{
    private const RULES = [
        'billing' => [[Notification::PRIVATE_BILLING_TYPE, 'payment_received', 'payment_failed', 'invoice_available', 'refund_succeeded'], ['invoice_id', 'payment_id']],
        'orders' => [[Notification::PRIVATE_ORDER_DRAFT_TYPE, 'checkout_placed', 'order_placed', 'order_confirmed', 'order_cancelled', 'order_status_changed', 'shipment_dispatched', 'shipment_delivered'], ['order_id', 'shipment_id']],
        'reviews' => [[Notification::PRIVATE_REVIEW_INVITATION_TYPE], ['review_id']],
        'promotions' => [['flash_sale'], ['flash_sale_id']],
        'account' => [['customer_created', 'customer_updated', 'customer_activated', 'customer_deactivated', 'loyalty'], ['case_public_id', 'expires_at']],
    ];

    public static function values(): array
    {
        return [...array_keys(self::RULES), 'system'];
    }

    public static function for(Notification $notification): string
    {
        $data = $notification->data ?? [];
        foreach (self::RULES as $category => [$types, $markers]) {
            if (in_array($notification->type, $types, true) || in_array($data['type'] ?? null, $types, true)) {
                return $category;
            }
            if ($category === 'promotions' && ($data['purpose'] ?? null) === 'offers') {
                return $category;
            }
            foreach ($markers as $marker) {
                if (isset($data[$marker])) {
                    return $category;
                }
            }
        }

        return 'system';
    }

    public static function filter(Builder $query, string $category): void
    {
        foreach (self::RULES as $name => [$types, $markers]) {
            $matches = function (Builder $scope) use ($name, $types, $markers): void {
                $scope->whereIn('system_notifications.type', $types)
                    ->orWhere(fn (Builder $data) => $data->whereNotNull('system_notifications.data->type')
                        ->whereIn('system_notifications.data->type', $types));
                if ($name === 'promotions') {
                    $scope->orWhere(fn (Builder $data) => $data->whereNotNull('system_notifications.data->purpose')
                        ->where('system_notifications.data->purpose', 'offers'));
                }
                foreach ($markers as $marker) {
                    $scope->orWhereNotNull("system_notifications.data->{$marker}");
                }
            };
            if ($name === $category) {
                $query->where($matches);

                return;
            }
            $query->whereNot($matches);
        }
    }
}
