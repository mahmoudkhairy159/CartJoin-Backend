<?php

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\SupportTicket;
use Prettus\Repository\Eloquent\BaseRepository;

class SupportTicketRepository extends BaseRepository
{
    public function model()
    {
        return SupportTicket::class;
    }

    /**
     * Get all Support Tickets with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->filter($filters);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one Support Ticket by ID with relationships and field selection
     *
     * @return SupportTicket|null
     */
    public function getOneById(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
        $query = $this->model->where('id', $id);

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
    }

    /**
     * Create a new Support Ticket
     */
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    /**
     * Update a Support Ticket
     */
    public function updateOne(array $data, int $id)
    {
        $ticket = $this->model->findOrFail($id);
        $ticket->update($data);

        return $ticket->fresh();
    }

    /**
     * Delete a Support Ticket
     */
    public function deleteOne(int $id)
    {
        $ticket = $this->model->findOrFail($id);

        return $ticket->delete();
    }
}
