<?php

namespace Modules\Core\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\SupportTicketServiceInterface;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Core\App\Http\Requests\Driver\SupportTicket\StoreSupportTicketRequest;
use Modules\Core\App\resources\Driver\SupportTicket\SupportTicketCollection;
use Modules\Core\App\resources\Driver\SupportTicket\SupportTicketResource;
use Modules\Driver\App\Models\Driver;

class SupportTicketController extends Controller
{
    use ApiResponseTrait;

    protected SupportTicketServiceInterface $supportTicketService;

    protected $_config;

    protected $guard;

    public function __construct(SupportTicketServiceInterface $supportTicketService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->supportTicketService = $supportTicketService;
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $driver = Auth::guard($this->guard)->user();
            $filters = request()->all();
            $with = ['reviewedBy'];
            $perPage = request()->get('per_page', 15);

            $data = $this->supportTicketService->getByCreator(
                Driver::class,
                $driver->id,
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
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSupportTicketRequest $request)
    {
        try {
            $driver = Auth::guard($this->guard)->user();
            $data = $request->validated();

            $data['status'] = SupportTicketStatus::SUBMITTED->value;
            $data['created_by_type'] = Driver::class;
            $data['created_by_id'] = $driver->id;

            $ticket = $this->supportTicketService->create($data);

            // Handle image upload after creating the ticket
            if ($request->hasFile('image')) {
                $ticket->image = $ticket->uploadFile($request->file('image'), 'support_tickets');
                $ticket->save();
            }

            if (! $ticket) {
                return $this->messageResponse(
                    __('core::app.support-tickets.created-failed'),
                    false,
                    400
                );
            }

            return $this->successResponse(
                new SupportTicketResource($ticket->load('reviewedBy')),
                __('core::app.support-tickets.created-successfully'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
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
            $driver = Auth::guard($this->guard)->user();
            $with = ['reviewedBy'];
            $ticket = $this->supportTicketService->find($id, $with);

            if (! $ticket) {
                return $this->errorResponse(
                    [],
                    __('core::app.support-tickets.support-ticket').' '.__('app.not-found'),
                    404
                );
            }

            // Check if the ticket belongs to the current driver
            if ($ticket->created_by_type !== Driver::class ||
                $ticket->created_by_id !== $driver->id) {

                return $this->errorResponse(
                    [],
                    __('app.unauthorized'),
                    403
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
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
