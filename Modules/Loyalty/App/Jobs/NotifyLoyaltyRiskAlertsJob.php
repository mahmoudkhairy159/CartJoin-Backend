<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Notification\App\Contracts\NotificationServiceInterface;

final class NotifyLoyaltyRiskAlertsJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(NotificationServiceInterface $notifications): void
    {
        $alerts = LoyaltyRiskAlert::where('tenant_id', $this->tenantId)
            ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value, LoyaltyRiskAlertStatus::INVESTIGATING->value])
            ->where('created_at', '>=', now()->subDay());
        $recipients = Admin::query()->with('role')->where('is_active', 1)->where('blocked', 0)
            ->get()->filter(fn (Admin $admin) => $admin->hasPermission('loyalty.risk-monitor'));

        $alerts->eachById(function (LoyaltyRiskAlert $alert) use ($notifications, $recipients): void {
            foreach ($recipients as $admin) {
                DB::transaction(function () use ($alert, $admin, $notifications): void {
                    $claimed = DB::table('loyalty_risk_alert_notifications')->insertOrIgnore([
                        'tenant_id' => $alert->tenant_id, 'loyalty_risk_alert_id' => $alert->id,
                        'admin_id' => $admin->id, 'created_at' => now(),
                    ]);
                    if ($claimed === 0) {
                        return;
                    }

                    $notifications->sendToUser($admin, 'Loyalty alert', 'A loyalty alert is available to review.', ['database'], [
                        '_notification_tenant_id' => (int) $alert->tenant_id,
                        'loyalty_alert_public_id' => $alert->public_id,
                        'url' => '/loyalty/risk-alerts',
                        'translations' => [
                            'en' => ['title' => 'Loyalty alert', 'message' => 'A loyalty alert is available to review.'],
                            'ar' => ['title' => 'تنبيه ولاء', 'message' => 'يتوفر تنبيه ولاء للمراجعة.'],
                        ],
                    ]);
                }, 3);
            }
        }, 100);
    }
}
