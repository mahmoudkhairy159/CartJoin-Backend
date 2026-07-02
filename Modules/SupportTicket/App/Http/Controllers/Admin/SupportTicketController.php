<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Http\Requests\Admin\SupportTickets\UpdateSupportTicketRequest;
use Modules\SupportTicket\App\resources\Admin\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\Admin\SupportTicket\SupportTicketResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupportTicketController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected SupportTicketServiceInterface $supportTicketService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:support-tickets.show'])->only(['index', 'show']);
        $this->middleware(['permission:support-tickets.update'])->only(['update']);
        $this->middleware(['permission:support-tickets.export'])->only(['export']);
    }

    protected function getService(): SupportTicketServiceInterface
    {
        return $this->supportTicketService;
    }

    protected function resourceClass(): string
    {
        return SupportTicketResource::class;
    }

    protected function collectionClass(): string
    {
        return SupportTicketCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only([
            'search',
            'status',
            'priority',
            'tenantId',
            'creatorType',
            'creatorId',
            'assignedType',
            'assignedId',
            'reviewedBy',
            'dateRange',
        ]);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'creator', 'assigned', 'reviewedBy'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'creator', 'assigned', 'reviewedBy', 'messages', 'attachments'];
    }

    protected function notFoundMessage(): string
    {
        return __('supportticket::app.support-tickets.not-found');
    }

    protected function updatedMessage(): string
    {
        return __('supportticket::app.support-tickets.updated-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateSupportTicketRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function export(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }
}
