<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\FlashSale\App\Enums\FlashSaleProposalStatus;

final class FlashSaleProposal extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'flash_sale_id', 'vendor_id', 'variant_id', 'sale_price', 'stock_limit',
        'per_buyer_limit', 'max_markdown_per_unit', 'allow_stacking', 'status', 'revision',
        'submitted_by', 'reviewed_by', 'reviewed_at', 'reason', 'approved_enrollment_id', 'replaces_proposal_id',
    ];

    protected $casts = [
        'sale_price' => 'decimal:2', 'max_markdown_per_unit' => 'decimal:2', 'allow_stacking' => 'boolean',
        'status' => FlashSaleProposalStatus::class, 'reviewed_at' => 'immutable_datetime',
    ];
}
