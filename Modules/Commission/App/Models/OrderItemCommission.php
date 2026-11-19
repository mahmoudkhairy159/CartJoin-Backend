<?php

declare(strict_types=1);

namespace Modules\Commission\App\Models;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Exceptions\SettledCommissionMutationException;
use Modules\Commission\App\Filters\OrderItemCommissionFilter;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class OrderItemCommission extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $table = 'order_item_commissions';

    protected $fillable = [
        'tenant_id',
        'order_id',
        'order_item_id',
        'vendor_id',
        'gross_amount',
        'commission_base_amount',
        'commission_amount',
        'commission_percentage',
        'commission_type',
        'commission_value',
        'commission_rule_id',
        'resolution_source',
        'resolution_trace',
        'base_components',
        'currency_id',
        'status',
        'settled_at',
        'available_at',
        'funding_occurred_at',
        'funding_recorded_at',
    ];

    protected $casts = [
        'gross_amount' => 'decimal:2',
        'commission_base_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'commission_percentage' => 'decimal:2',
        'commission_type' => CommissionRuleType::class,
        'commission_value' => 'decimal:2',
        'resolution_trace' => 'array',
        'base_components' => 'array',
        'status' => CommissionStatus::class,
        'settled_at' => 'datetime',
        'available_at' => 'immutable_datetime',
        'funding_occurred_at' => 'immutable_datetime',
        'funding_recorded_at' => 'immutable_datetime',
        'created_at' => 'datetime',
    ];

    /** Keep the persisted-state lock through the actual Eloquent write. */
    public function save(array $options = []): bool
    {
        if (! $this->exists) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            $persisted = $this->lockedOriginal();
            if ($this->isDirty() && $persisted->settlementIsFinal()) {
                throw new SettledCommissionMutationException($this);
            }

            return parent::save($options);
        });
    }

    public function delete()
    {
        if (! $this->exists) {
            return parent::delete();
        }

        return $this->getConnection()->transaction(function () {
            if ($this->lockedOriginal()->settlementIsFinal()) {
                throw new SettledCommissionMutationException($this);
            }

            return parent::delete();
        });
    }

    private function lockedOriginal(): self
    {
        $tenantId = (int) $this->getRawOriginal('tenant_id');
        $contextId = app(TenantContextInterface::class)->id();
        abort_unless($tenantId > 0 && ($contextId === null || $contextId === $tenantId), 404);
        $persisted = $this->newQuery()->where('tenant_id', $tenantId)
            ->whereKey($this->getRawOriginal($this->getKeyName()))->lockForUpdate()->first();
        abort_if($persisted === null, 404);

        return $persisted;
    }

    private function settlementIsFinal(): bool
    {
        return $this->status === CommissionStatus::SETTLED || $this->settled_at !== null;
    }

    public function modelFilter(): string
    {
        return $this->provideFilter(OrderItemCommissionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * The order this commission was captured against.
     *
     * `order_id` has always been a column on this table (and a filterable one),
     * but there was no relation behind it, so anything wanting the human
     * `order_number` — the admin commission picker, the dropdown search — had
     * to join by hand. Read-only in practice: the column is written once by
     * `CreateOrderItemCommissionAction` and frozen with the rest of the row.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * The purchased line this commission was captured against.
     *
     * `order_item_id` has always been a column here, but with no relation
     * behind it every surface rendering a commission could only show the bare
     * id — "#4711" instead of the product that earned it. `order_items` holds
     * the immutable checkout snapshot (product_id, product_name, variant_name,
     * sku), so this hop stays readable even after the product is deleted.
     *
     * Read-only in practice: the column is written once by
     * CreateOrderItemCommissionAction and frozen with the rest of the row.
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'commission_rule_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(CommissionAdjustment::class, 'order_item_commission_id');
    }

    public function isSettled(): bool
    {
        return $this->status === CommissionStatus::SETTLED;
    }

    /** @return array<string, mixed>|null */
    public function rateSnapshot(): ?array
    {
        foreach ($this->resolution_trace ?? [] as $entry) {
            if (($entry['tier'] ?? null) === 'rate_snapshot' && is_array($entry['snapshot'] ?? null)) {
                return $entry['snapshot'];
            }
        }

        return null;
    }

    /**
     * Guard: settled rows are immutable by construction. Any attempt to
     * mutate the money columns on a settled commission must throw rather
     * than silently rewriting financial history.
     *
     * @throws SettledCommissionMutationException
     */
    public function guardNotSettled(): void
    {
        $this->getConnection()->transaction(function (): void {
            if ($this->lockedOriginal()->settlementIsFinal()) {
                throw new SettledCommissionMutationException($this);
            }
        });
    }
}
