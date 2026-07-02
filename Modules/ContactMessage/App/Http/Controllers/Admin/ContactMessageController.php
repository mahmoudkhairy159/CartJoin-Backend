<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ContactMessage\App\Contracts\ContactMessageServiceInterface;
use Modules\ContactMessage\App\Http\Requests\Admin\ContactMessages\UpdateContactStatusRequest;
use Modules\ContactMessage\App\resources\Admin\ContactMessage\ContactMessageCollection;
use Modules\ContactMessage\App\resources\Admin\ContactMessage\ContactMessageResource;

class ContactMessageController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected ContactMessageServiceInterface $contactMessageService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:contact-messages.show'])->only(['index', 'show']);
        $this->middleware(['permission:contact-messages.update'])->only(['updateStatus']);
        $this->middleware(['permission:contact-messages.destroy'])->only(['destroy']);
    }

    protected function getService(): ContactMessageServiceInterface
    {
        return $this->contactMessageService;
    }

    protected function resourceClass(): string
    {
        return ContactMessageResource::class;
    }

    protected function collectionClass(): string
    {
        return ContactMessageCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'status', 'userId', 'tenantId', 'assignedToId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'user', 'assignedTo', 'updatedBy'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'user', 'assignedTo', 'updatedBy', 'replies'];
    }

    protected function notFoundMessage(): string
    {
        return __('contactmessage::app.contact-messages.not-found');
    }

    protected function updatedMessage(): string
    {
        return __('contactmessage::app.contact-messages.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('contactmessage::app.contact-messages.deleted-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    /**
     * Update the status (and optional feedback/assignment) of a contact message.
     */
    public function updateStatus(UpdateContactStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->contactMessageService->updateStatus($id, $request->validated());

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
