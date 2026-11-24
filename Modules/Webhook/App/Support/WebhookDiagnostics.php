<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;

final class WebhookDiagnostics
{
    public static function mayView(Request $request): bool
    {
        $guard = $request->routeIs('admin-api.*') ? 'admin-api' : 'tenant-api';

        return $request->user($guard)?->hasPermission('webhook-deliveries.diagnostics') ?? false;
    }

    public static function safeError(?string $message): ?string
    {
        return match ($message) {
            null,
            'Non-2xx response.',
            'Connection failed or timed out.',
            'Destination could not be resolved safely.',
            'Endpoint became unavailable before send.',
            'Endpoint unavailable or destination changed.',
            'Review publication superseded.',
            'Replay window expired.',
            'Abandoned: reserved attempt exceeded its lease before completion.' => $message,
            default => __('webhook::app.unavailable-error-detail'),
        };
    }

    public static function retainsResponse(?int $size, ?CarbonInterface $at): bool
    {
        // Old attempts may contain raw receiver content. Only new metadata summaries qualify.
        return $size !== null && $at?->gt(now()->subDays((int) config('webhook.response_retention_days', 7)));
    }
}
