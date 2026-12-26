<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public, immutable images used by a tenant's published storefront design. */
class StorefrontDesignAssetController extends Controller
{
    public function __construct(private readonly StorefrontDesignServiceInterface $design) {}

    public function show(int $tenant, string $asset, string $file): StreamedResponse
    {
        return $this->design->assetResponse($tenant, $asset, $file);
    }
}
