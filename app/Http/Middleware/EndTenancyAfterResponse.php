<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EndTenancyAfterResponse
{
    public function __construct(private TenantContextInterface $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } finally {
            $this->context->end();
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->end();
    }
}
