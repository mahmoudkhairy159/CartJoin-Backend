<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

class SetApiLanguage
{
    private const SUPPORTED_LOCALES = ['en', 'ar'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('Accept-Language');
        $locale = $this->preferredLocale($header);
        $queryLocale = $request->query('locale');

        if (in_array($queryLocale, self::SUPPORTED_LOCALES, true)) {
            $editorPreview = $request->routeIs('admin-api.content-blocks.show', 'admin-api.navigation-menus.show', 'tenant-api.cms-pages.preview');
            $storefrontFallback = $header === null && $request->routeIs(
                'user-api.storefront.*',
                'user-api.banners.*',
                'user-api.cms.*',
                'user-api.faqs.*',
                'user-api.faq-categories.*',
            );
            if ($editorPreview || $storefrontFallback) {
                $locale = $queryLocale;
            }
        }

        App::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $request->attributes->get('tenant_default_locale', App::getLocale()));
        $response->setVary('Accept-Language', false);

        return $response;
    }

    private function preferredLocale(?string $header): string
    {
        foreach (AcceptHeader::fromString($header)->all() as $preference) {
            if ($preference->getQuality() <= 0) {
                continue;
            }

            $locale = strtolower(preg_split('/[-_]/', $preference->getValue(), 2)[0]);
            if (in_array($locale, self::SUPPORTED_LOCALES, true)) {
                return $locale;
            }
        }

        return 'en';
    }
}
