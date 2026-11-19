<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Requests\Admin\Banner;

use Modules\Banner\App\Http\Requests\BannerRequest;

// Tenant ownership is immutable after an admin creates a banner.
class UpdateBannerRequest extends BannerRequest {}
