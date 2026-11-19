<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Modules\PriceList\App\Enums\PriceListCsvStatus;

final class PriceListCsvRun extends Model
{
    use BelongsToCurrentTenant, HasUuids, MassPrunable;

    protected $table = 'price_list_csv_runs';

    protected $fillable = [
        'tenant_id', 'price_list_id', 'price_list_version_id', 'tenant_admin_id', 'kind', 'status',
        'draft_revision', 'applied_revision', 'row_count', 'error_count', 'errors', 'validated_rows', 'csv', 'expires_at',
    ];

    protected $hidden = ['validated_rows', 'csv'];

    protected $casts = [
        'kind' => PriceListCsvKind::class,
        'status' => PriceListCsvStatus::class,
        'draft_revision' => 'integer',
        'applied_revision' => 'integer',
        'row_count' => 'integer',
        'error_count' => 'integer',
        'errors' => 'array',
        'validated_rows' => 'array',
        'expires_at' => 'immutable_datetime',
    ];

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }
}
