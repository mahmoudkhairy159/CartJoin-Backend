<?php

declare(strict_types=1);

namespace Modules\Shipping\App\DTOs;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Modules\Shipping\App\Enums\FulfillmentActorType;

final readonly class FulfillmentContext
{
    public function __construct(public FulfillmentActorType $type, public int $actorId, public ?int $tenantId, public ?int $vendorId = null)
    {
        if ($actorId < 1 || ($tenantId !== null && $tenantId < 1)
            || ! in_array($type, [FulfillmentActorType::PLATFORM, FulfillmentActorType::TENANT, FulfillmentActorType::VENDOR], true)
            || ($type !== FulfillmentActorType::PLATFORM && $tenantId === null)
            || ($type === FulfillmentActorType::VENDOR && ($vendorId === null || $vendorId < 1))
            || ($type !== FulfillmentActorType::VENDOR && $vendorId !== null)) {
            throw new \InvalidArgumentException('Invalid authenticated fulfillment context.');
        }
    }

    public static function authenticated(): self
    {
        $guard = Auth::getDefaultDriver();
        $actor = in_array($guard, ['admin-api', 'tenant-api', 'vendor-api'], true) ? Auth::guard($guard)->user() : null;
        if (! $actor) {
            throw new AuthorizationException;
        }
        $type = match ($guard) {
            'admin-api' => FulfillmentActorType::PLATFORM,
            'tenant-api' => FulfillmentActorType::TENANT,
            default => FulfillmentActorType::VENDOR,
        };
        $tenantId = app(TenantContextInterface::class)->id();
        if ($type !== FulfillmentActorType::PLATFORM && (! $tenantId
            || ($type === FulfillmentActorType::TENANT && (int) $actor->tenant_id !== $tenantId))) {
            throw new AuthorizationException;
        }

        return new self($type, (int) $actor->id, $tenantId,
            $type === FulfillmentActorType::VENDOR ? (int) $actor->vendor_id : null);
    }
}
