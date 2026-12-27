<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentEventRepositoryInterface;
use Modules\Payment\App\Models\PaymentEvent;

class PaymentEventRepository extends CustomBaseRepository implements PaymentEventRepositoryInterface
{
    public function model(): string
    {
        return PaymentEvent::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): PaymentEvent
    {
        // The webhook boundary must distinguish a duplicate receipt from an actual write failure.
        return DB::transaction(fn () => $this->requireStored($this->model->newQuery()->create($data)));
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentEvent
    {
        return PaymentEvent::where('idempotency_key', $idempotencyKey)->first();
    }

    public function hasReceipt(int $tenantId, int $eventId): bool
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($eventId)->exists();
    }

    public function markProcessed(int $tenantId, int $id): void
    {
        $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->update([
            'processed' => true,
            'processed_at' => now(),
        ]);
    }

    public function tenantForReceipt(int $eventId): ?int
    {
        $id = $this->model->newQuery()->whereKey($eventId)->value('tenant_id');

        return $id === null ? null : (int) $id;
    }

    public function forTenant(int $tenantId, int $eventId, bool $lock = false): ?PaymentEvent
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($eventId);
    }

    public function lockForTenantOrFail(int $tenantId, int $eventId): PaymentEvent
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($eventId);
    }

    public function orphan(int $eventId, bool $lock = false): ?PaymentEvent
    {
        return $this->model->newQuery()->whereNull('tenant_id')->where('idempotency_key', 'like', 'orphan:%')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($eventId);
    }

    public function saveChanges(PaymentEvent $record, array $changes): void
    {
        if (! $record->forceFill($changes)->save()) {
            throw new \RuntimeException('Payment event changes were not persisted.');
        }
    }
}
