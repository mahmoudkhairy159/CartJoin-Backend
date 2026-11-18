<?php

declare(strict_types=1);

namespace Modules\Product\App\DTOs;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Enums\ProductReviewActorType;

final readonly class ProductReviewContext
{
    public function __construct(public ProductReviewActorType $type, public ?int $actorId, public ?int $tenantId, public ?int $vendorId = null) {}

    public static function authenticated(): self
    {
        $guard = Auth::getDefaultDriver();
        $actor = in_array($guard, ['admin-api', 'tenant-api', 'vendor-api'], true) ? Auth::guard($guard)->user() : null;
        if (! $actor) {
            throw new AuthorizationException;
        }
        $type = match ($guard) {
            'admin-api' => ProductReviewActorType::PLATFORM, 'tenant-api' => ProductReviewActorType::TENANT, default => ProductReviewActorType::VENDOR
        };
        $tenantId = app(TenantContextInterface::class)->id();
        if ($type !== ProductReviewActorType::PLATFORM && (! $tenantId || ($type === ProductReviewActorType::TENANT && (int) $actor->tenant_id !== $tenantId))) {
            throw new AuthorizationException;
        }

        return new self($type, (int) $actor->id, $type === ProductReviewActorType::PLATFORM ? null : $tenantId,
            $type === ProductReviewActorType::VENDOR ? (int) $actor->vendor_id : null);
    }
}
