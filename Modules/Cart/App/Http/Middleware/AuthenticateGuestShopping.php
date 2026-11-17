<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateGuestShopping
{
    public function __construct(private readonly GuestShoppingServiceInterface $guests, private readonly TenantContextInterface $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->tenant->id();
        abort_if($tenantId === null, 404);
        $session = $this->guests->resolve((string) $request->header('X-Guest-Token', ''), $tenantId);
        $request->attributes->set('guest.shopping', $session);
        // Only the explicit guest route allowlist receives this principal. A guest token
        // is never accepted by the normal JWT account, wallet, or loyalty routes.
        $guard = Auth::guard('user-api');
        $previous = $guard->user();
        $guard->setUser($session->user);
        try {
            return $next($request);
        } finally {
            $guard->forgetUser();
            if ($previous) {
                $guard->setUser($previous);
            }
        }
    }
}
