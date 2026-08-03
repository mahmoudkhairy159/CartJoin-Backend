<?php

declare(strict_types=1);

namespace Modules\Payment\App\Exceptions;

use RuntimeException;

/**
 * Thrown when the order's currency is not supported by the resolved gateway.
 *
 * Surfaced to the client as HTTP 422 — the caller must pick a different
 * gateway or change the order's currency before re-attempting checkout.
 */
class CurrencyMismatchException extends RuntimeException
{
    public static function forGateway(string $currencyCode, string $provider, array $supported): self
    {
        $list = $supported === [] ? 'any' : implode(', ', $supported);

        return new self(
            "The order currency \"{$currencyCode}\" is not supported by the \"{$provider}\" gateway (supports: {$list})."
        );
    }
}
