<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\TenantAdmin\App\Enums\Gender;

class TenantAdminProfile extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'tenant_admin_profiles';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'admin_id',
        'preferred_locale',
        'bio',
        'preferences',
        'additional_information',
        'date_of_birth',
        'gender',
        'nationality',
        'national_id',
    ];

    public $timestamps = false;

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'preferences' => 'array',
        'additional_information' => 'array',
        'date_of_birth' => 'date',
        'gender' => Gender::class,
    ];

    /**
     * Get the admin that owns the profile.
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(TenantAdmin::class, 'admin_id');
    }
}
