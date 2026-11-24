<?php

declare(strict_types=1);

namespace Modules\Notification\App\Support;

use Illuminate\Http\Request;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Models\Notification;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class InboxAction
{
    public static function url(Notification $notification, string $category, Request $request): ?string
    {
        $recipient = $notification->inbox_user_type;
        $data = $notification->data ?? [];
        $relativeUrl = self::relativeUrl($data['url'] ?? null, $recipient);

        if ($notification->type === Notification::PRIVATE_SUPPORT_TYPE && ($id = self::id($data['support_ticket_id'] ?? null)) !== null) {
            return match ($recipient) {
                User::class => '/account/support?ticket='.$id,
                Admin::class, TenantAdmin::class => '/support-tickets/'.$id,
                default => null,
            };
        }

        if ($notification->type === Notification::PRIVATE_ORDER_DRAFT_TYPE && $recipient === User::class) {
            return self::draftUrl((int) $notification->tenant_id, $data['url'] ?? null, $request);
        }
        if ($notification->type === Notification::PRIVATE_BILLING_TYPE && $recipient === TenantAdmin::class) {
            return '/subscription';
        }
        if ($category === 'reviews') {
            return match ($recipient) {
                User::class => '/account/reviews',
                TenantAdmin::class => '/reviews',
                default => $relativeUrl,
            };
        }
        if ($category === 'orders' || $category === 'billing') {
            $invoiceId = self::id($data['invoice_id'] ?? null);
            $orderId = self::id($data['order_id'] ?? null);

            return match (true) {
                $recipient === User::class && $invoiceId !== null => '/account/invoices/'.$invoiceId,
                $recipient === User::class && $orderId !== null => '/account/orders',
                in_array($recipient, [TenantAdmin::class, VendorAdmin::class], true) && $orderId !== null => '/orders/'.$orderId,
                default => $relativeUrl,
            };
        }
        if (($data['type'] ?? null) === 'flash_sale') {
            return self::flashSaleUrl($recipient, $data);
        }
        if ($recipient === User::class && $category === 'account') {
            return match (true) {
                isset($data['case_public_id']) => '/account/gift-cards',
                isset($data['days'], $data['expires_at']) => '/account/loyalty',
                default => $relativeUrl,
            };
        }

        return $relativeUrl;
    }

    public static function relativeUrl(mixed $url, ?string $recipient): ?string
    {
        if (! is_string($url) || ! preg_match('~\A(/(?:[A-Za-z0-9_/-]*))(?:\?lang=(?:en|ar))?\z~', $url, $parts)) {
            return null;
        }

        $paths = match ($recipient) {
            User::class => '|shop|cart|flash(?:/[A-Za-z0-9_-]+)?|(?:product|pages|page)/[A-Za-z0-9_-]+'
                .'|account(?:/(?:orders|reviews|wallet|loyalty|gift-cards|wishlist|notifications|invoices/[1-9][0-9]*))?',
            Admin::class => 'dashboard|orders(?:/[1-9][0-9]*)?|invoices|subscription|flash-sales|tenants|notifications|support-tickets',
            TenantAdmin::class => 'dashboard|orders(?:/[1-9][0-9]*)?|subscription|flash-sales(?:/[1-9][0-9]*)?|reviews|notifications|support-tickets|loyalty'
                .'|inventory/balances|webhooks(?:/[1-9][0-9]*)?',
            VendorAdmin::class => 'dashboard|orders(?:/[1-9][0-9]*)?|reviews|flash-sales|notifications',
            default => null,
        };

        return $paths !== null && preg_match('~\A/(?:'.$paths.')\z~', $parts[1]) === 1 ? $url : null;
    }

    private static function draftUrl(int $tenantId, mixed $url, Request $request): ?string
    {
        if (! is_string($url) || $tenantId < 1
            || ! preg_match('~\A(https?://[^/?#]+)/order-drafts/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\?lang=(?:en|ar)\z~', $url, $parts)) {
            return null;
        }

        $key = 'notification.draft_origin.'.$tenantId;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, app(TenantDomainServiceInterface::class)->canonicalUrl($tenantId)
                ?? (config('invoice.order_draft_storefronts', [])[$tenantId] ?? null));
        }
        $origin = $request->attributes->get($key);

        return is_string($origin) && DiscoveryOrigin::allows($origin) && $parts[1] === rtrim($origin, '/')
            ? $url
            : null;
    }

    private static function flashSaleUrl(?string $recipient, array $data): ?string
    {
        $id = self::id($data['flash_sale_id'] ?? null);
        if ($recipient === TenantAdmin::class && $id !== null) {
            return '/flash-sales/'.$id;
        }
        $url = $data['url'] ?? null;
        if ($recipient === User::class && is_string($url)
            && preg_match('~\A/flash/([^/]+)\z~', $url, $parts)
            && preg_match('/\A[\p{L}\p{N}_-]+\z/u', rawurldecode($parts[1]))) {
            return '/flash/'.rawurlencode(rawurldecode($parts[1]));
        }

        return null;
    }

    private static function id(mixed $value): ?int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value > 0 ? (int) $value : null;
        }

        return null;
    }
}
