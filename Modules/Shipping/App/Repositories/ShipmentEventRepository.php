<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Contracts\ShipmentEventRepositoryInterface;
use Modules\Shipping\App\Models\ShipmentEvent;

class ShipmentEventRepository extends CustomBaseRepository implements ShipmentEventRepositoryInterface
{
    public function model(): string
    {
        return ShipmentEvent::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Append-only tracking-event insert. Wrapped in the parent's transactional
     * createOne (no file fields).
     */
    public function create(array $data): ShipmentEvent
    {
        /** @var ShipmentEvent $event */
        $event = $this->createOne($data);
        if (! $event instanceof ShipmentEvent || ! $event->exists) {
            throw new \RuntimeException('Failed to persist ShipmentEvent.');
        }

        return $event;
    }
}
