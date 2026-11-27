<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public, immutable images used by a tenant's published storefront design. */
class StorefrontDesignAssetController extends Controller
{
    public function show(int $tenant, string $asset, string $file): StreamedResponse
    {
        abort_unless(in_array($asset, ['logo_url', 'favicon_url', 'share_image_url'], true), 404);
        abort_unless(preg_match('/^[0-9a-f-]{36}\.(?:png|jpg|jpeg|gif|webp)$/iD', $file) === 1, 404);

        $path = 'storefront-design/'.$tenant.'/'.$asset.'/'.$file;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
