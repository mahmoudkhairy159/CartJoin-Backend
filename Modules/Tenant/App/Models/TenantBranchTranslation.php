<?php

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Cviebrock\EloquentSluggable\Sluggable;

class TenantBranchTranslation extends Model
{
    use HasFactory, Sluggable;

    protected $table = 'tenant_branch_translations';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_branch_id',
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
