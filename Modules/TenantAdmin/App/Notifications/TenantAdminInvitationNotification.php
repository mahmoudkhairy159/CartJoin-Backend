<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;

final class TenantAdminInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private int $tenantId,
        private int $invitationId,
        private string $tokenHash,
        private string $tenantName,
        private string $acceptUrl,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Tenant::withoutActiveScope()->where('is_active', 1)->whereKey($this->tenantId)->exists()
            && TenantAdminInvitation::query()->where('tenant_id', $this->tenantId)->where('token_hash', $this->tokenHash)
                ->find($this->invitationId)?->status() === 'pending';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('tenantadmin::app.staff.invitation-subject', ['tenant' => $this->tenantName]))
            ->line(__('tenantadmin::app.staff.invitation-content', ['tenant' => $this->tenantName]))
            ->action(__('tenantadmin::app.staff.invitation-open'), $this->acceptUrl);
    }
}
