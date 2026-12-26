<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Models\Notification;
use Modules\User\App\Models\User;

final readonly class ReviewReminderInbox
{
    public function __construct(
        private NotificationRepositoryInterface $notifications,
        private TenantContextInterface $tenant,
    ) {}

    public function accept(int $tenantId, int $userId, string $language, string $title, string $body): void
    {
        if ($this->tenant->id() !== $tenantId || DB::transactionLevel() < 1) {
            throw new \DomainException('Review invitations require an active tenant transaction.');
        }

        // The caller locks the work and commits the notification and accepted state together.
        $this->notifications->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'user_type' => User::class,
            'channel' => 'database',
            'type' => Notification::PRIVATE_REVIEW_INVITATION_TYPE,
            'status' => 'sent',
            'sent_at' => now(),
            'translations' => [$language => ['title' => $title, 'message' => $body]],
            'data' => ['_notification_tenant_id' => $tenantId],
        ]);
    }
}
