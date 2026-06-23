<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tax\App\Filters\TaxExemptionFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class TaxExemption extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'tax_exemptions';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'tax_registration_number',
        'is_active',
        'expires_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(TaxExemptionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
