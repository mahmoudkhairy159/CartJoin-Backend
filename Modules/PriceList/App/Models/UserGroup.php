<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\PriceList\App\Filters\UserGroupFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class UserGroup extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasActiveScope,
        HasFactory;

    protected $table = 'user_groups';

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'is_default',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(UserGroupFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_group_members', 'user_group_id', 'user_id');
    }
}
