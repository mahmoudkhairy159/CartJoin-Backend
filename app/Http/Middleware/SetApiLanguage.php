<?php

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
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $acceptLanguage = $request->header('Accept-Language');

        // Define the supported languages
        $supportedLanguages = ['en', 'ar'];

        // Default to 'en' if Accept-Language header is missing or not supported
        $lang = in_array($acceptLanguage, $supportedLanguages, true) ? $acceptLanguage : 'en';

        App::setLocale($lang);

        return $next($request);
    }
}
