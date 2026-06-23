<?php

namespace Modules\Tenant\App\Models;

use App\Traits\HasActiveScope;
use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Traits\TracksUserActionsTrait;

// use Modules\Tenant\Database\Factories\TenantOwnerFactory;

class TenantOwner extends Model
{
    use HasActiveScope,
        HasFactory,
        TracksUserActionsTrait,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'tenant_owners';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'title',
        'image',
        'phone',
        'email',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function boot()
    {
        parent::boot();

        static::bootTracksUserActions();
    }
}
