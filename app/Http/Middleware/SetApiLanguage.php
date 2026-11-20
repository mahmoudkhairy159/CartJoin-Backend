<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetApiLanguage
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $acceptLanguage = $request->header('Accept-Language');

        // Define the supported languages
        $supportedLanguages = ['en', 'ar'];

        if ($request->routeIs('user-api.storefront.*', 'user-api.banners.*', 'user-api.cms.*')) {
            $acceptLanguage = $acceptLanguage !== null
                ? $request->getPreferredLanguage($supportedLanguages)
                : $request->query('locale');
        }

        $editorLocale = $request->query('locale');
        if (in_array($editorLocale, $supportedLanguages, true)
            && $request->routeIs('admin-api.content-blocks.show', 'admin-api.navigation-menus.show', 'tenant-api.cms-pages.preview')) {
            $acceptLanguage = $editorLocale;
        }

        // Default to 'en' if Accept-Language header is missing or not supported
        $lang = in_array($acceptLanguage, $supportedLanguages, true) ? $acceptLanguage : 'en';

        App::setLocale($lang);

        return $next($request);
    }
}
