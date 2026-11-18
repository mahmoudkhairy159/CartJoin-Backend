<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

class StorefrontDesign extends Model
{
    use BelongsToCurrentTenant;

    protected $fillable = ['tenant_id', 'revision', 'draft', 'published'];

    protected $casts = [
        'revision' => 'integer',
        'draft' => 'array',
        'published' => 'array',
    ];
}
