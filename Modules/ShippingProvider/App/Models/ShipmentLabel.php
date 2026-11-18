<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Traits\UploadFileTrait;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Filters\ShipmentLabelFilter;
use Modules\Tenant\App\Models\Tenant;

class ShipmentLabel extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory,
        UploadFileTrait;

    public const FILES_DIRECTORY = 'shipment-labels';

    protected $table = 'shipment_labels';

    protected $fillable = [
        'tenant_id',
        'shipment_id',
        'provider_id',
        'label_path',
        'tracking_number',
    ];

    protected $appends = ['label_url'];

    public function modelFilter(): string
    {
        return $this->provideFilter(ShipmentLabelFilter::class);
    }

    protected function getLabelUrlAttribute()
    {
        if ($this->label_path && str_starts_with($this->label_path, 'shipping-test-labels/')) {
            return Storage::disk('local')->temporaryUrl($this->label_path, now()->addMinutes(5));
        }

        return $this->label_path ? $this->getFileUrl($this->label_path) : null;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ShippingProvider::class, 'provider_id');
    }

    /**
     * Soft reference to the Shipping module's Shipment row. Not a constrained
     * FK at the Eloquent level (the rows live in different modules) so the
     * relation resolves lazily and tolerates a missing shipment row.
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
