<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant;

use Modules\FlashSale\App\Http\Requests\Marketplace\CampaignPageRequest;

final class ListProposalsRequest extends CampaignPageRequest
{
    protected function vendorId(): ?int
    {
        return null;
    }
}
