<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ContactMessage\App\Models\ContactMessage;

class ContactMessageRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ContactMessage::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function queryForExport(array $filters = []): Builder
    {
        return $this->model
            ->with(['tenant', 'user', 'assignedTo', 'updatedBy'])
            ->select([
                'id',
                'tenant_id',
                'user_id',
                'name',
                'email',
                'phone',
                'subject',
                'message',
                'status',
                'assigned_to_id',
                'updated_by_id',
                'updated_by_type',
                'ip_address',
                'feedback',
                'created_at',
                'updated_at',
            ])
            ->filter($filters)
            ->orderBy('id', 'asc');
    }
}
