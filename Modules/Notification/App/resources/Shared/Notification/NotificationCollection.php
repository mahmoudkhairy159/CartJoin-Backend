<?php

declare(strict_types=1);

namespace Modules\Notification\App\resources\Shared\Notification;

use Illuminate\Http\Resources\Json\ResourceCollection;

class NotificationCollection extends ResourceCollection
{
    public function __construct($resource, private readonly int $unreadCount)
    {
        parent::__construct($resource);
    }

    public function toArray($request): array
    {
        return [
            'items' => NotificationResource::collection($this->collection),
            'unread_count' => $this->unreadCount,
            'pagination' => [
                'current_page' => $this->currentPage(),
                'per_page' => $this->perPage(),
                'total' => $this->total(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
            ],
        ];
    }
}
