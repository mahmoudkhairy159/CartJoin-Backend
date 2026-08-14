<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * GAP-001: delivered to the invited email address (never to a VendorAdmin
 * model — the recipient does not have an account yet), so this is always
 * dispatched via Notification::route('mail', $email)->notify(...).
 *
 * The plaintext token is only ever available in-memory at invite/resend
 * time — it is embedded in this one-shot email and never logged, stored, or
 * returned by any API response.
 */
class VendorAdminInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        protected string $vendorName,
        protected string $token,
        protected int $expiresInHours,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('vendoradmin::app.vendor.vendor_staff.invite.email-subject', ['vendor' => $this->vendorName]))
            ->line(__('vendoradmin::app.vendor.vendor_staff.invite.email-intro', ['vendor' => $this->vendorName]))
            ->action(
                __('vendoradmin::app.vendor.vendor_staff.invite.email-action'),
                url(config('vendoradmin.invite_accept_url', '/vendor/invites/accept').'?token='.$this->token)
            )
            ->line(__('vendoradmin::app.vendor.vendor_staff.invite.email-expiry', ['hours' => $this->expiresInHours]));
    }
}
