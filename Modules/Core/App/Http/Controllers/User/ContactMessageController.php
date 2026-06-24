<?php

namespace Modules\Core\App\Http\Controllers\User;

use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Events\ContactMessageCreated;
use Modules\Core\App\Http\Requests\User\Contacts\StoreContactMessageRequest;
use Modules\Core\App\Repositories\ContactMessageRepository;

class ContactMessageController extends Controller
{

    use ApiResponseTrait;


    protected $contactMessageRepository;

    protected $_config;
    protected $guard;

    public function __construct(ContactMessageRepository $contactMessageRepository)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:' . $this->guard);
        $this->_config = request('_config');
        $this->contactMessageRepository = $contactMessageRepository;
    }
    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreContactMessageRequest $request)
    {
        try {
            $data = array_filter($request->validated());
            $created = $this->contactMessageRepository->createNewContactMessage($data);


            if (!$created) {
                return $this->messageResponse(
                    __('core::app.contact-messages.failed'),
                    false,
                    400
                );
            }
            // Dispatch the event
            event(new ContactMessageCreated($created));
            return $this->messageResponse(
                __('core::app.contact-messages.created'),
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
}
