<?php

namespace Modules\Core\App\Services;

use Modules\Core\App\Contracts\SupportTicketServiceInterface;
use Modules\Core\App\Models\SupportTicket;
use Modules\Core\App\Repositories\SupportTicketRepository;

class SupportTicketService implements SupportTicketServiceInterface
{
    public function __construct(
        protected SupportTicketRepository $supportTicketRepository
    ) {}

    /**
     * Get paginated list of support tickets with optional filters and relationships.
     */
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        $query = $this->supportTicketRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $withCount
        );

        return $query->paginate($perPage);
    }

    /**
     * Create a new support ticket.
     */
    public function create(array $data): SupportTicket
    {
        return $this->supportTicketRepository->createOne($data);
    }

    /**
     * Find a support ticket by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        return $this->supportTicketRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update a support ticket by ID.
     */
    public function update(int $id, array $data)
    {
        return $this->supportTicketRepository->updateOne($data, $id);
    }

    /**
     * Get support tickets by creator (user or driver).
     */
    public function getByCreator(
        string $creatorType,
        int $creatorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ) {
        $filters['createdByType'] = $creatorType;
        $filters['createdById'] = $creatorId;

        $query = $this->supportTicketRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $withCount
        );

        return $query->paginate($perPage);
    }
}
