<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FlashSaleProposalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'flash_sale_id' => (int) $this->flash_sale_id,
            'variant_id' => (int) $this->variant_id,
            'vendor_id' => (int) $this->vendor_id,
            'sale_price' => $this->sale_price,
            'stock_limit' => (int) $this->stock_limit,
            'per_buyer_limit' => $this->per_buyer_limit === null ? null : (int) $this->per_buyer_limit,
            'max_markdown_per_unit' => $this->max_markdown_per_unit,
            'max_discount_exposure' => bcmul($this->max_markdown_per_unit, (string) $this->stock_limit, 2),
            'allow_stacking' => $this->allow_stacking,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'revision' => (int) $this->revision,
            'reason' => $this->reason,
            'approved_enrollment_id' => $this->approved_enrollment_id === null ? null : (int) $this->approved_enrollment_id,
            'replaces_proposal_id' => $this->replaces_proposal_id === null ? null : (int) $this->replaces_proposal_id,
        ];
    }
}
