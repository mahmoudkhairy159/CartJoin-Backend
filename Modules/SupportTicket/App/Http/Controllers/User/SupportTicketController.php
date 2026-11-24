<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Modules\SupportTicket\App\Http\Controllers\SupportTicketController as BaseController;
use Modules\SupportTicket\App\Http\Requests\SupportTicketConversationRequest;
use Modules\SupportTicket\App\Http\Requests\User\SupportTickets\StoreSupportTicketRequest;
use Modules\SupportTicket\App\resources\User\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\User\SupportTicket\SupportTicketResource;

class SupportTicketController extends BaseController
{
    protected const GUARD = 'user-api';

    protected const RESOURCE = SupportTicketResource::class;

    protected const COLLECTION = SupportTicketCollection::class;

    public function store(StoreSupportTicketRequest $request): JsonResponse
    {
        return $this->result($this->service->submit($this->actor($request), $request->validated(), $request->header('Idempotency-Key')), 201);
    }

    public function followUp(SupportTicketConversationRequest $request, int $id): JsonResponse
    {
        return $this->result($this->service->followUp($this->actor($request), $id, $request->validated(), $request->header('Idempotency-Key')), 201);
    }
}
