<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\ContactMessage\App\Contracts\ContactMessageServiceInterface;
use Modules\ContactMessage\App\Http\Requests\User\ContactMessages\StoreContactMessageRequest;
use Modules\ContactMessage\App\resources\User\ContactMessage\ContactMessageCollection;
use Modules\ContactMessage\App\resources\User\ContactMessage\ContactMessageResource;

class ContactMessageController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected ContactMessageServiceInterface $contactMessageService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * List the authenticated user's own contact messages.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->contactMessageService->getAll(
                filters: ['userId' => Auth::guard($this->guard)->id()],
                with: [],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page')),
            );

            return $this->successResponse(new ContactMessageCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * Submit a new contact message.
     */
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        try {
            $this->contactMessageService->createOne($request->validated());

            return $this->messageResponse(
                __('contactmessage::app.contact-messages.created-successfully'),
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
     * Show a contact message owned by the authenticated user.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $message = $this->contactMessageService->findOneById($id);

            // Ownership check — cross-owner access returns 404, never 403.
            if ((int) $message->user_id !== (int) Auth::guard($this->guard)->id()) {
                return $this->errorResponse([], __('contactmessage::app.contact-messages.not-found'), 404);
            }

            return $this->successResponse(new ContactMessageResource($message));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('contactmessage::app.contact-messages.not-found'), 404);
        }
    }
}
