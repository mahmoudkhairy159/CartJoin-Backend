<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\MarketplaceOps\App\Enums\ServiceCaseKind;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;
use Modules\MarketplaceOps\App\Filters\ServiceCaseFilter;

class ServiceCase extends Model
{
    use BelongsToCurrentTenant, Filterable, ImmutableTenantAssignment;

    protected $table = 'marketplace_service_cases';

    protected $attributes = ['status' => 1, 'revision' => 1, 'kind' => 4];

    protected $fillable = ['tenant_id', 'vendor_id', 'owner_id', 'order_id', 'document_id', 'source_reference', 'kind', 'status', 'revision', 'title', 'opening_message', 'due_at', 'idempotency_key', 'request_hash', 'created_by'];

    protected $casts = [
        'kind' => ServiceCaseKind::class,
        'status' => ServiceCaseStatus::class,
        'revision' => 'integer',
        'due_at' => 'immutable_datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(ServiceCaseFilter::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServiceCaseEvent::class, 'case_id')->orderBy('id');
    }
}
