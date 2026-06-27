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
     * Update a Support Ticket.
     * Signature kept compatible with CustomBaseRepository::updateOne($id) —
     * the base declares `$id` untyped, so the override must not narrow it to
     * `int` (a fatal LSP violation on PHP 8.x that prevents the app booting).
     */
    public function updateOne(array $data, $id)
    {
        $ticket = $this->model->findOrFail($id);
        $ticket->update($data);

        return $ticket->fresh();
    }
}
