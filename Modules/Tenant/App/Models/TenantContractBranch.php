<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\App\Traits\ScopedByAdminTenantContract;

class TenantContractBranch extends Model
{
    use HasFactory;
        // ScopedByAdminTenantContract;

    protected $table = 'tenant_contract_branches';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_contract_id',
        'tenant_branch_id',
    ];

    /**
     * Get the contract that this branch link belongs to.
     */
    public function tenantContract(): BelongsTo
    {
        return $this->belongsTo(TenantContract::class, 'tenant_contract_id');
    }

    /**
     * Get the branch that this link belongs to.
     */
    public function tenantBranch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class, 'tenant_branch_id');
    }
}
