<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Filters\BranchAddressFilter;

class BranchAddress extends Model
{
    use Filterable,
        HasFactory;

    protected $table = 'branch_addresses';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'country_id',
        'state_id',
        'city_id',
        'line1',
        'line2',
        'postal_code',
        'latitude',
        'longitude',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(BranchAddressFilter::class);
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
