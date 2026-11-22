<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Enums\TenantDomainStatus;

final class TenantDomain extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = [];

    protected $hidden = ['verification_token'];

    protected $casts = [
        'status' => TenantDomainStatus::class,
        'verified_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    public function txtName(): string
    {
        return '_cartjoin-verification.'.$this->hostname;
    }

    public function txtValue(): string
    {
        return 'cartjoin='.$this->verification_token;
    }
}
