<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\App\Casts\IntegerEnumName;
use Modules\Core\App\Enums\UploadSessionStatus;

final class UploadSession extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_COMMITTED = 'committed';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'tenant_id',
        'actor_id',
        'actor_type',
        'upload_group_uuid',
        'model',
        'disk',
        's3_key',
        'file_name',
        'file_type',
        'file_size_bytes',
        'status',
        'expires_at',
    ];

    protected $casts = [
        'status' => IntegerEnumName::class.':'.UploadSessionStatus::class,

        'tenant_id' => 'integer',
        'actor_id' => 'integer',
        'file_size_bytes' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
