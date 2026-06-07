<?php

namespace Modules\Admin\App\Models;

use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\Admin\App\Filters\AdminsFilter;
use Modules\Notification\App\Models\AdminFcmToken;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class Admin extends Authenticatable implements JWTSubject
{
    use Filterable;
    use HasFactory;
    use Notifiable;
    use UploadFileTrait;

    public function modelFilter()
    {
        return $this->provideFilter(AdminsFilter::class);
    }

    /**
     * The attributes that are mass assignable.
     */
    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    protected $table = 'admins';

    public const FILES_DIRECTORY = 'admins';

    protected $appends = ['image_url'];

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'birth_date',
        'password',
        'image',
        'role_id',
        'status',
        'blocked',
        'created_by',
        'updated_by',
        'login_attempts',
        'last_failed_login_at',
        'last_login_at',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'last_failed_login_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function setPasswordAttribute($value)
    {
        $this->attributes['password'] = Hash::make($value);
    }

    /**
     * Get the role that owns the admin.
     */
    public function role()
    {
        return $this->belongsTo(\Modules\Admin\App\Models\Role::class, 'role_id');
    }

    public function permissions()
    {
        if (! $this->role) {
            return collect([]);
        }

        return collect($this->role->permissions);
    }

    public function hasPermission($permission)
    {
        if (! $this->role) {
            return false;
        }
        if ($this->role->permission_type == \Modules\Admin\App\Models\Role::PERMISSION_TYPE_ALL) {
            return true;
        }
        if ($this->role->permission_type == \Modules\Admin\App\Models\Role::PERMISSION_TYPE_CUSTOM && ! $this->role->permissions) {
            return false;
        }
        if (in_array($permission, $this->role->permissions)) {
            return true;
        }

        return false;
    }

    public function otps()
    {
        return $this->hasMany(\Modules\Admin\App\Models\AdminOTP::class, 'admin_id');
    }

    /****************************  Notification  *************************************************/
    public function routeNotificationForFcm()
    {
        return $this->fcmTokens()->pluck('token')->toArray() ?? '';
    }

    public function fcmTokens()
    {
        return $this->hasMany(AdminFcmToken::class, 'admin_id');
    }

    public function supervisedContracts()
    {
        return $this->belongsToMany(\Modules\Tenant\App\Models\TenantContract::class, 'tenant_contract_supervisors', 'admin_id', 'tenant_contract_id')
            ->withTimestamps();
    }
}
