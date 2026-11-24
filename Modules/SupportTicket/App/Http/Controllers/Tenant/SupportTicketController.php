<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Modules\SupportTicket\App\Http\Controllers\SupportTicketController as BaseController;
use Modules\SupportTicket\App\Http\Requests\Tenant\SupportTickets\UpdateSupportTicketRequest;
use Modules\SupportTicket\App\resources\Tenant\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\Tenant\SupportTicket\SupportTicketResource;

class SupportTicketController extends BaseController
{
    protected const GUARD = 'tenant-api';

    protected const RESOURCE = SupportTicketResource::class;

    protected const COLLECTION = SupportTicketCollection::class;

    protected const FILTERS = self::STAFF_FILTERS;

    public function update(UpdateSupportTicketRequest $request, int $id): JsonResponse
    {
        $this->service->change($this->actor($request), $id, $request->validated(), 'update');

        return $this->messageResponse(__('supportticket::app.support-tickets.updated-successfully'));
    }
}
