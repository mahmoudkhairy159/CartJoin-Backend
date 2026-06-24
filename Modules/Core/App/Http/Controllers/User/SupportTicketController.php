<?php

namespace Modules\Core\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\SupportTicketServiceInterface;
use Modules\Core\App\Enums\SupportTicketStatus;
use Modules\Core\App\Http\Requests\User\SupportTicket\StoreSupportTicketRequest;
use Modules\Core\App\resources\Api\SupportTicket\SupportTicketCollection;
use Modules\Core\App\resources\Api\SupportTicket\SupportTicketResource;
use Modules\User\App\Models\User;

class SupportTicketController extends Controller
{
    use ApiResponseTrait;

    protected SupportTicketServiceInterface $supportTicketService;

    protected $_config;

    protected $guard;

    public function __construct(SupportTicketServiceInterface $supportTicketService)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->_config = request('_config');
        $this->supportTicketService = $supportTicketService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $user = Auth::guard($this->guard)->user();
            $filters = request()->all();
            $with = ['reviewedBy'];
            $perPage = request()->get('per_page', 15);

            $data = $this->supportTicketService->getByCreator(
                User::class,
                $user->id,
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
     * Store a newly created resource in storage.
     */
    public function store(StoreSupportTicketRequest $request)
    {
        try {
            $user = Auth::guard($this->guard)->user();
            $data = $request->validated();

            // Handle image upload
            $ticket = $this->supportTicketService->create([
                'description' => $data['description'],
                'status' => SupportTicketStatus::SUBMITTED->value,
                'created_by_type' => User::class,
                'created_by_id' => $user->id,
            ]);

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
            $user = Auth::guard($this->guard)->user();
            $with = ['reviewedBy'];
            $ticket = $this->supportTicketService->find($id, $with);

            if (! $ticket) {
                return $this->errorResponse(
                    [],
                    __('core::app.support-tickets.support-ticket').' '.__('basemodule::app.not-found'),
                    404
                );
            }

            // Check if the ticket belongs to the current user
            if ($ticket->created_by_type !== User::class ||
                $ticket->created_by_id !== $user->id) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.unauthorized'),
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
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
