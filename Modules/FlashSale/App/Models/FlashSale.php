<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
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
        'published_at',
        'archived_at',
        'allows_stacking',
        'accepts_vendor_proposals',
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
        'published_at' => 'datetime',
        'archived_at' => 'datetime',
        'allows_stacking' => 'boolean',
        'accepts_vendor_proposals' => 'boolean',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereNotNull('published_at')
            ->whereIn('status', [FlashSaleStatus::DRAFT, FlashSaleStatus::ACTIVE]);
    }

    public function scopeLiveAt(Builder $query, \DateTimeInterface $at): Builder
    {
        return $query->published()->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
    }

    public function phase(?\DateTimeInterface $at = null): string
    {
        $at ??= now();

        return match (true) {
            $this->archived_at !== null => 'archived',
            $this->isCancelled() => 'cancelled',
            $this->isEnded() => 'ended',
            $this->published_at === null || $this->starts_at === null || $this->ends_at === null => 'draft',
            $this->ends_at <= $at => 'ended',
            $this->starts_at > $at => 'scheduled',
            default => 'active',
        };
    }

    public function tapActivity(Model $activity): void
    {
        $activity->setAttribute('tenant_id', $this->tenant_id);
    }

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
