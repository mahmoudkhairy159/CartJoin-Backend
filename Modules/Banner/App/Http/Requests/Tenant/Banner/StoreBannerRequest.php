<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Tenant\Banner;

use Modules\Banner\App\Http\Requests\BannerRequest;

// The service stamps the tenant from the authenticated tenant context.
class StoreBannerRequest extends BannerRequest {}
