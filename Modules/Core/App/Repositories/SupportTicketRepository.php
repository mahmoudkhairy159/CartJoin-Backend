<?php

namespace Modules\Core\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\SupportTicket;

class SupportTicketRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return SupportTicket::class;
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
}
