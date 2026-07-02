<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Http\Requests\User\SupportTickets\StoreSupportTicketRequest;
use Modules\SupportTicket\App\resources\User\SupportTicket\SupportTicketCollection;
use Modules\SupportTicket\App\resources\User\SupportTicket\SupportTicketResource;
use Modules\User\App\Models\User;

class SupportTicketController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected SupportTicketServiceInterface $supportTicketService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * List the authenticated user's own support tickets.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->supportTicketService->getByCreator(
                User::class,
                (int) Auth::guard($this->guard)->id(),
                filters: $request->only(['search', 'status', 'priority', 'dateRange']),
                with: [],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page')),
            );

            return $this->successResponse(new SupportTicketCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * Submit a new support ticket.
     */
    public function store(StoreSupportTicketRequest $request): JsonResponse
    {
        try {
            $this->supportTicketService->createOne($request->validated());

            return $this->messageResponse(
                __('supportticket::app.support-tickets.created-successfully'),
                true,
                201,
            );
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    /**
     * Show a support ticket owned by the authenticated user.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $ticket = $this->supportTicketService->findOneById($id, with: ['messages', 'attachments']);

            // Ownership check — cross-owner access returns 404, never 403.
            if (
                $ticket->creator_type !== User::class
                || (int) $ticket->creator_id !== (int) Auth::guard($this->guard)->id()
            ) {
                return $this->errorResponse([], __('supportticket::app.support-tickets.not-found'), 404);
            }

            return $this->successResponse(new SupportTicketResource($ticket));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('supportticket::app.support-tickets.not-found'), 404);
        }
    }
}
