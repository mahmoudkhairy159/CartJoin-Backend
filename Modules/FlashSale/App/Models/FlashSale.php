<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Filters\FlashSaleFilter;
use Modules\Tenant\App\Models\Tenant;

class FlashSale extends Model implements TranslatableContract
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        TracksUserActionsTrait,
        Translatable,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'flash-sales';

    public $translatedAttributes = [
        'name',
        'slug',
        'description',
    ];

    protected $appends = ['image_url'];

    protected $table = 'flash_sales';

    protected $fillable = [
        'tenant_id',
        'status',
        'starts_at',
        'ends_at',
        'image',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'status' => FlashSaleStatus::class,
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function isActive(): bool
    {
        return $this->status === FlashSaleStatus::ACTIVE;
    }

    public function isDraft(): bool
    {
        return $this->status === FlashSaleStatus::DRAFT;
    }

    public function isEnded(): bool
    {
        return $this->status === FlashSaleStatus::ENDED;
    }

    public function isCancelled(): bool
    {
        return $this->status === FlashSaleStatus::CANCELLED;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(FlashSaleFilter::class);
    }

    protected function getImageUrlAttribute()
    {
        return $this->image ? $this->getFileUrl($this->image) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(FlashSaleProduct::class, 'flash_sale_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(FlashSaleTranslation::class, 'flash_sale_id');
    }
}
