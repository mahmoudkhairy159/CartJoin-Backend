<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardCaseSeverity;
use Modules\GiftCard\App\Enums\GiftCardCaseStatus;
use Modules\GiftCard\App\Jobs\NotifyGiftCardCaseJob;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;

final readonly class GiftCardCaseNotifier
{
    public function __construct(
        private GiftCardOperationsRepositoryInterface $repository,
        private GiftCardCaseService $cases,
        private TenantAdminServiceInterface $tenantAdmins,
        private NotificationServiceInterface $notifications,
    ) {}

    public function queueDue(int $tenantId): void
    {
        $this->scheduleEscalations($tenantId);
        $this->repository->cases($tenantId)->whereNotNull('notification_due_at')->where('notification_due_at', '<=', now())
            ->select('id', 'public_id', 'notification_sequence')->chunkById(100, function ($cases) use ($tenantId): void {
                foreach ($cases as $case) {
                    NotifyGiftCardCaseJob::dispatch($tenantId, $case->public_id, $case->notification_sequence);
                }
            });
    }

    private function scheduleEscalations(int $tenantId): void
    {
        $after = now()->subHours(max(1, (int) config('giftcard.operations.escalation_hours', 4)));
        $this->repository->cases($tenantId)->where('kind', GiftCardCaseKind::SECURITY->value)
            ->whereIn('status', [GiftCardCaseStatus::OPEN->value, GiftCardCaseStatus::ACKNOWLEDGED->value])
            ->where('severity', GiftCardCaseSeverity::HIGH->value)->whereNull('escalated_at')
            ->whereNotNull('notification_sent_at')->whereNull('notification_due_at')->where('notification_sent_at', '<=', $after)
            ->select('id')->chunkById(100, function ($cases) use ($tenantId): void {
                foreach ($cases as $row) {
                    DB::transaction(function () use ($tenantId, $row): void {
                        $case = $this->repository->cases($tenantId)->lockForUpdate()->findOrFail($row->id);
                        if ($case->escalated_at !== null || ! in_array($case->status, [GiftCardCaseStatus::OPEN, GiftCardCaseStatus::ACKNOWLEDGED], true)) {
                            return;
                        }

                        $this->repository->saveCase($case, [
                            'escalated_at' => now(),
                            'notification_due_at' => now(),
                            'notification_sequence' => $case->notification_sequence + 1,
                        ]);
                        $this->cases->appendEvent($case, 'escalated', null, null);
                    }, 3);
                }
            });
    }

    public function send(int $tenantId, string $publicId, int $sequence): void
    {
        DB::transaction(function () use ($tenantId, $publicId, $sequence): void {
            $case = $this->repository->cases($tenantId)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($case->notification_sequence !== $sequence || $case->notification_due_at === null || $case->status->isClosed()) {
                return;
            }

            $recipients = 0;
            $security = $case->kind === GiftCardCaseKind::SECURITY;
            $tenantPermission = $security ? 'gift-cards.security.manage' : 'gift-cards.reconciliation.manage';
            $platformPermission = $security ? 'gift-cards.security-monitor' : 'gift-cards.reconcile';

            foreach ($this->tenantAdmins->notificationRecipients($tenantId, $tenantPermission) as $admin) {
                $this->deliver($case, $sequence, $admin, 'tenant_admin');
                $recipients++;
            }
            if ($security || $case->severity === GiftCardCaseSeverity::HIGH) {
                foreach ($this->repository->activeAdmins() as $admin) {
                    if ($admin->hasPermission($platformPermission)) {
                        $this->deliver($case, $sequence, $admin, 'admin');
                        $recipients++;
                    }
                }
            }
            if ($recipients !== 0) {
                $this->repository->saveCase($case, ['notification_due_at' => null, 'notification_sent_at' => now()]);
            } else {
                $this->repository->saveCase($case, ['notification_due_at' => now()->addHour()]);
            }
        }, 3);
    }

    private function deliver(GiftCardCase $case, int $sequence, Model $recipient, string $surface): void
    {
        if (! $this->repository->reserveNotification($case, $sequence, $surface, (int) $recipient->getKey())) {
            return;
        }

        $security = $case->kind === GiftCardCaseKind::SECURITY;
        $messageKey = $case->escalated_at ? 'escalation_message' : 'case_notification_message';
        $translations = [];
        foreach (['en', 'ar'] as $locale) {
            $translations[$locale] = [
                'title' => trans('giftcard::operations.'.($security ? 'security_notification_title' : 'reconciliation_notification_title'), [], $locale),
                'message' => trans('giftcard::operations.'.$messageKey, [], $locale),
            ];
        }

        $this->notifications->sendToUser(
            $recipient,
            $translations['en']['title'],
            $translations['en']['message'],
            ['database'],
            [
                '_notification_tenant_id' => (int) $case->tenant_id,
                'case_public_id' => $case->public_id,
                'case_type' => $case->kind->key(),
                'translations' => $translations,
            ],
        );
    }
}
