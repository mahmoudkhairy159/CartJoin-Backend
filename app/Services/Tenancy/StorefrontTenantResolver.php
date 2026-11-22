<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Models\Tenant;

final readonly class StorefrontTenantResolver
{
    public function __construct(private TenantContextInterface $context, private TenantHostSelector $selector) {}

    public function resolve(Request $request): ?int
    {
        try {
            return (int) $this->resolveTenant($request)->getKey();
        } catch (TenantNotResolvable) {
            return null;
        }
    }

    public function resolveTenant(Request $request): Tenant
    {
        $customer = Auth::guard('user-api')->check();
        $actorTenantId = null;
        if (! $customer) {
            foreach (['tenant-api', 'vendor-api'] as $guard) {
                $selected = Auth::guard($guard)->user()?->tenant_id;
                if ($selected !== null) {
                    $actorTenantId = (int) $selected;
                    break;
                }
            }
        }

        return $this->context->resolve(
            $this->selector->resolve($request, $actorTenantId),
            $customer ? Surface::CUSTOMER : Surface::STOREFRONT_PUBLIC,
            $request->route()?->getName(),
        );
    }
}
