<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Filters\BranchVendorAccessFilter;

class BranchVendorAccess extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'branch_vendor_access';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'vendor_id',
        'can_stock',
        'can_fulfill',
    ];

    protected $casts = [
        'can_stock' => 'boolean',
        'can_fulfill' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(BranchVendorAccessFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class, 'branch_id');
    }
}
