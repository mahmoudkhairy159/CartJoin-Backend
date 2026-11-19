<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Tenant\App\Models\TenantSetting;

class PriceListVersion extends Model
{
    use BelongsToCurrentTenant;

    public const HEADER_FIELDS = [
        'name', 'currency_id', 'audience_type', 'user_group_id', 'priority', 'is_active', 'valid_from', 'valid_to',
        'company_id', 'location_id', 'channel_id',
    ];

    protected $casts = [
        'audience_type' => PriceListAudience::class,
        'priority' => 'integer',
        'revision' => 'integer',
        'is_active' => 'boolean',
        'valid_from' => 'immutable_date',
        'valid_to' => 'immutable_date',
        'percentage_adjustment' => 'decimal:4',
        'company_id' => 'integer',
        'location_id' => 'integer',
        'channel_id' => 'integer',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListVersionItem::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function userGroup(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class);
    }

    public function tenantSettings(): BelongsTo
    {
        return $this->belongsTo(TenantSetting::class, 'tenant_id', 'tenant_id');
    }

    public static function utcTimestamp(DateTimeInterface $value): string
    {
        return CarbonImmutable::instance($value)->utc()->format('Y-m-d H:i:s.u');
    }

    protected function activatesAt(): Attribute
    {
        return $this->publicationTimestamp();
    }

    protected function publishedAt(): Attribute
    {
        return $this->publicationTimestamp();
    }

    protected function cancelledAt(): Attribute
    {
        return $this->publicationTimestamp();
    }

    private function publicationTimestamp(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC'),
            set: static fn (?DateTimeInterface $value) => $value === null ? null : self::utcTimestamp($value),
        );
    }
}
