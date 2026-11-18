<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantTranslation extends Model
{
    use HasFactory, Sluggable;

    protected $fillable = [
        'tenant_id',
        'locale',
        'name',
        'slug',
    ];

    public $timestamps = false;

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['name', 'id'],
                'separator' => '-',
            ],
        ];
    }
}
