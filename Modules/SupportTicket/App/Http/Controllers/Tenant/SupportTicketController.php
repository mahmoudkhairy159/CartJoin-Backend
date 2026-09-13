<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Http\Requests\Tenant\SupportTickets\UpdateSupportTicketRequest;
use Modules\SupportTicket\App\resources\Tenant\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\Tenant\SupportTicket\SupportTicketResource;

class SupportTicketController extends BaseController
{
    protected string $guard;

    protected array $_config = [];

    public function __construct(
        protected SupportTicketServiceInterface $supportTicketService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:support-tickets.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:support-tickets.update'])->only(['update']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'status',
            'priority',
        ];
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'status', 'priority', 'creatorType', 'creatorId', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['creator', 'reviewedBy'];
    }

    protected function showWith(): array
    {
        return ['creator', 'reviewedBy', 'messages', 'attachments'];
    }

    protected function notFoundMessage(): string
    {
        return __('supportticket::app.support-tickets.not-found');
    }

    protected function updatedMessage(): string
    {
        return __('supportticket::app.support-tickets.updated-successfully');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a "not found" message so it maps to 404, never 403 (Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $ticket = $this->supportTicketService->findOneById($id);

        if ((int) $ticket->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateSupportTicketRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
