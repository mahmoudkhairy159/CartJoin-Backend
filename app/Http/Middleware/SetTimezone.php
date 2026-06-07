<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

class SetTimezone
{
    /**
     * Handle an incoming request.
     *
     * The client should send timezone via:
     * - Header: X-Timezone (e.g., 'Asia/Dubai', 'America/New_York')
     * - Or fallback to authenticated user's timezone if available
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $timezone = $this->resolveTimezone($request);

        // Validate the timezone
        if ($this->isValidTimezone($timezone)) {
            // Store timezone in request for easy access throughout the request lifecycle
            $request->attributes->set('timezone', $timezone);
        }

        return $next($request);
    }

    /**
     * Resolve timezone from request
     */
    protected function resolveTimezone(Request $request): string
    {
        return $request->header('X-Timezone') ?? 'Africa/Cairo';
    }

    /**
     * Validate if the timezone is valid
     */
    protected function isValidTimezone(string $timezone): bool
    {
        try {
            new \DateTimeZone($timezone);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}