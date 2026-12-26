<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Modules\SupportTicket\App\Http\Controllers\SupportTicketController as BaseController;
use Modules\SupportTicket\App\Http\Requests\Admin\SupportTickets\UpdateSupportTicketRequest;
use Modules\SupportTicket\App\Http\Requests\ListSupportTicketsRequest;
use Modules\SupportTicket\App\Http\Requests\SupportTicketActionRequest;
use Modules\SupportTicket\App\resources\Admin\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\Admin\SupportTicket\SupportTicketResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupportTicketController extends BaseController
{
    protected const GUARD = 'admin-api';

    protected const RESOURCE = SupportTicketResource::class;

    protected const COLLECTION = SupportTicketCollection::class;

    public function update(UpdateSupportTicketRequest $request, int $id): JsonResponse
    {
        $this->service->change($this->actor($request), $id, $request->validated(), 'update');

        return $this->messageResponse(__('supportticket::app.support-tickets.updated-successfully'));
    }

    public function routeLegacy(SupportTicketActionRequest $request, int $id, int $tenantId): JsonResponse
    {
        return $this->result($this->service->routeLegacy($this->actor($request), $id, $tenantId, $request->validated()));
    }

    public function export(ListSupportTicketsRequest $request): BinaryFileResponse
    {
        $response = $this->service->export($request->filters());
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
