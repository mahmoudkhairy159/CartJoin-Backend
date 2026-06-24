<?php

namespace Modules\Core\App\Http\Controllers\Admin;


use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Http\Requests\Admin\Contacts\UpdateContactStatusRequest;
use Modules\Core\App\Repositories\ContactMessageRepository;
use Modules\Core\App\resources\Admin\ContactMessage\ContactMessageCollection;
use Modules\Core\App\resources\Admin\ContactMessage\ContactMessageResource;

class ContactMessageController extends Controller
{

    use ApiResponseTrait;


    protected $contactMessageRepository;

    protected $_config;
    protected $guard;

    public function __construct(ContactMessageRepository $contactMessageRepository)
    {


        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->contactMessageRepository = $contactMessageRepository;
        // permissions
        $this->middleware('auth:' . $this->guard);
        $this->middleware(['permission:contact-messages.show'])->only(['index', 'show']);
        $this->middleware(['permission:contact-messages.create'])->only(['store']);
        $this->middleware(['permission:contact-messages.update'])->only(['update']);
        $this->middleware(['permission:contact-messages.destroy'])->only(['destroy']);
    }

    public function index()
    {
        try {
            $data = $this->contactMessageRepository
                ->filter(request()->all())
                ->orderBy('id', 'desc')->paginate(request()->limit ?? 15);
            return $this->successResponse(new ContactMessageCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
    /**
     * Update the specified resource in storage.
     */
    public function updateStatus(UpdateContactStatusRequest $request, $id)
    {
        try {
            $contactMessage = $this->contactMessageRepository->find($id);
            if (!$contactMessage) {
                return abort(404);
            }

            $data = array_filter($request->validated());
            $data['updated_by'] = auth()->guard($this->guard)->id();

            $updated = $this->contactMessageRepository->update($data, $id);

            if (!$updated) {
                return $this->messageResponse(
                    __("core::app.contact-messages.updated-failed"),
                    false,
                    400
                );
            }
            return $this->messageResponse(
                __("core::app.contact-messages.updated-successfully"),
                true,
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

    public function show($id)
    {
        try {
            $insuranceRequest = $this->contactMessageRepository->findOrFail($id);
            $data = new ContactMessageResource($insuranceRequest);

            return $this->successResponse(
                $data,
                '',
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $contactMessage = $this->contactMessageRepository->find($id);
            if (!$contactMessage) {
                return abort(404);
            }
            $deleted = $this->contactMessageRepository->delete($id);

            if (!$deleted) {
                return $this->messageResponse(
                    __("core::app.contact-messages.deleted-failed"),
                    false,
                    400
                );
            }

            return $this->messageResponse(
                __("core::app.contact-messages.deleted-successfully"),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
