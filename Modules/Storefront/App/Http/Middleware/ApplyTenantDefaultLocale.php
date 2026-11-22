<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class ApplyTenantDefaultLocale
{
    public function __construct(private TenantContextInterface $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->context->id();
        if ($tenantId === null || ! $request->routeIs('user-api.*') || $request->headers->has('Accept-Language')
            || $request->query->has('locale') || ! app()->bound(TenantSettingServiceInterface::class)) {
            return $next($request);
        }

        $locale = app(TenantSettingServiceInterface::class)->findByTenantId($tenantId)?->default_locale;
        if (! in_array($locale, ['en', 'ar'], true)) {
            return $next($request);
        }

        $previous = App::getLocale();
        $request->attributes->set('tenant_default_locale', $locale);
        App::setLocale($locale);
        try {
            return $next($request);
        } finally {
            App::setLocale($previous);
        }
    }
}
