<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Vendor;

use Modules\FlashSale\App\Http\Requests\Marketplace\CampaignPageRequest;

final class ListCampaignsRequest extends CampaignPageRequest
{
    protected function vendorId(): ?int
    {
        return (int) $this->user('vendor-api')->vendor_id;
    }
}
