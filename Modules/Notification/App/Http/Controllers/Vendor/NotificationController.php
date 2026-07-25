<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\Vendor;

use Modules\Notification\App\Http\Controllers\BaseUserNotificationController;

/**
 * Vendor Admin notification inbox + topic subscriptions.
 *
 * Reads are scoped to the authenticated vendor admin by (user_id, user_type)
 * exactly like the Tenant and User surfaces, so no tenant/vendor filter is
 * needed here: a VendorAdmin record is itself vendor-bound, and a vendor admin
 * can only ever resolve their own notification rows.
 *
 * There is no vendor_acl entry for this surface — it exposes only the caller's
 * own notifications, so `auth:vendor-api` is the complete authorization story
 * (same as the tenant-api and user-api inboxes).
 */
class NotificationController extends BaseUserNotificationController
{
    protected function guard(): string
    {
        return 'vendor-api';
    }
}
