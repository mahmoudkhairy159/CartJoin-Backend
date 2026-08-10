<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use App\Services\Tenancy\StorefrontTenantResolver as CanonicalStorefrontTenantResolver;
use Illuminate\Http\Request;

/** @deprecated Inject the canonical application tenancy resolver directly. */
final readonly class StorefrontTenantResolver
{
    public function __construct(private CanonicalStorefrontTenantResolver $resolver) {}

    public function resolve(Request $request): ?int
    {
        return $this->resolver->resolve($request);
    }
}
