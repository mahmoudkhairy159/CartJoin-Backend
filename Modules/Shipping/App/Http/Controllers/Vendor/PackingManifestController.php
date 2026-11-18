<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Vendor;

final class PackingManifestController extends \Modules\Shipping\App\Http\Controllers\Shared\PackingManifestController
{
    protected string $guard = 'vendor-api';
}
