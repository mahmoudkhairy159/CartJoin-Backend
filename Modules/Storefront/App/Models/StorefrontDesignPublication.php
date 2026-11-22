<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;

class StorefrontDesignPublication extends Model
{
    use BelongsToCurrentTenant;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'revision', 'scope', 'actor_id', 'snapshot', 'published_at'];

    protected $casts = [
        'revision' => 'integer',
        'scope' => StorefrontPublicationScope::class,
        'snapshot' => 'array',
        'published_at' => 'immutable_datetime',
    ];
}
