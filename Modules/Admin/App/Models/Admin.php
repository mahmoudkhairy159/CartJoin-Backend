<?php

declare(strict_types=1);

namespace Modules\Admin\App\Models;

use App\Traits\HasTokenVersion;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Modules\Admin\App\Enums\RolePermissionType;
use Modules\Admin\App\Filters\AdminsFilter;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Notification\App\Models\AdminFcmToken;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class Admin extends Authenticatable implements JWTSubject
{
    use Filterable;
    use HasFactory;
    use HasTokenVersion {
        tokenVersionRevokingAttributes as baseTokenVersionRevokingAttributes;
    }
    use Notifiable;
    use TracksUserActionsTrait;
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
        'is_active',
        'blocked',
        'login_attempts',
        'token_version',
        'last_failed_login_at',
        'last_login_at',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'last_failed_login_at' => 'datetime',
        'last_login_at' => 'datetime',
        'token_version' => 'integer',
    ];

    /**
     * role_id is a mass-assignable field but must also revoke sessions when
     * changed (privilege change), on top of the base HasTokenVersion set.
     */
    protected function tokenVersionRevokingAttributes(): array
    {
        return [...$this->baseTokenVersionRevokingAttributes(), 'role_id'];
    }

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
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
        return $this->belongsTo(Role::class, 'role_id');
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
        if ($this->role->permission_type === RolePermissionType::ALL) {
            return true;
        }
        if ($this->role->permission_type === RolePermissionType::CUSTOM && ! $this->role->permissions) {
            return false;
        }
        if (in_array($permission, $this->role->permissions ?? [])) {
            return true;
        }

        return false;
    }

    public function otps()
    {
        return $this->hasMany(AdminOTP::class, 'admin_id');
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
}
