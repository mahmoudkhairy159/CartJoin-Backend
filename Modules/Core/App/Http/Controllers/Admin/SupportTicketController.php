<?php

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\SupportTicketServiceInterface;
use Modules\Core\App\Http\Requests\Admin\SupportTicket\UpdateSupportTicketRequest;
use Modules\Core\App\resources\Admin\SupportTicket\SupportTicketCollection;
use Modules\Core\App\resources\Admin\SupportTicket\SupportTicketResource;

class SupportTicketController extends Controller
{
    use ApiResponseTrait;

    protected SupportTicketServiceInterface $supportTicketService;

    protected $_config;

    protected $guard;

    public function __construct(SupportTicketServiceInterface $supportTicketService)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->supportTicketService = $supportTicketService;

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:support-tickets.show'])->only(['index', 'show']);
        $this->middleware(['permission:support-tickets.update'])->only(['update']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = ['creator', 'reviewedBy'];
            $perPage = request()->get('per_page', 15);

            $data = $this->supportTicketService->list(
                $filters,
                $with,
                [],
                'created_at',
                'desc',
                $perPage
            );

            return $this->successResponse(
                new SupportTicketCollection($data),
                '',
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        try {
            $with = ['creator', 'reviewedBy'];
            $ticket = $this->supportTicketService->find($id, $with);

            if (! $ticket) {
                return $this->errorResponse(
                    [],
                    __('core::app.support-tickets.support-ticket').' '.__('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(
                new SupportTicketResource($ticket),
                '',
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSupportTicketRequest $request, $id)
    {
        try {
            $ticket = $this->supportTicketService->find($id);

            if (! $ticket) {
                return $this->errorResponse(
                    [],
                    __('core::app.support-tickets.support-ticket').' '.__('basemodule::app.not-found'),
                    404
                );
            }

            $data = array_filter($request->validated());

            // Set reviewed_by and reviewed_at if response or status is being updated
            if (isset($data['response']) || isset($data['status'])) {
                $data['reviewed_by'] = Auth::guard($this->guard)->id();
                $data['reviewed_at'] = now();
            }

            $updated = $this->supportTicketService->update($id, $data);

            if (! $updated) {
                return $this->messageResponse(
                    __('core::app.support-tickets.updated-failed'),
                    false,
                    400
                );
            }

            return $this->successResponse(
                new SupportTicketResource($updated->load(['creator', 'reviewedBy'])),
                __('core::app.support-tickets.updated-successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
