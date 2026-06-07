<?php

namespace Modules\Core\App\Contracts;

use Modules\Core\App\Models\SupportTicket;

interface SupportTicketServiceInterface
{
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
    );

    /**
     * Create a new support ticket.
     */
    public function create(array $data): SupportTicket;

    /**
     * Find a support ticket by ID with optional relationships and selected columns.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    );

    /**
     * Update a support ticket by ID.
     */
    public function update(int $id, array $data);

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
    );
}

