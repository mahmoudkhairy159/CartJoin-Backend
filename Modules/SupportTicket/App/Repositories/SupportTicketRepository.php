<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SupportTicket\App\Models\SupportTicket;

class SupportTicketRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return SupportTicket::class;
    }

    /**
     * Support tickets have a single optional image upload.
     */
    public function fileFields(): array
    {
        return ['image' => 'image'];
    }

    public function queryForExport(array $filters = []): Builder
    {
        return $this->model
            ->with(['tenant', 'creator', 'assigned', 'reviewedBy'])
            ->select([
                'id',
                'tenant_id',
                'subject',
                'description',
                'image',
                'creator_id',
                'creator_type',
                'assigned_id',
                'assigned_type',
                'status',
                'priority',
                'response',
                'reviewed_by',
                'reviewed_at',
                'created_at',
                'updated_at',
            ])
            ->filter($filters)
            ->orderBy('id', 'asc');
    }
}
