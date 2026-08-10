<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ContactMessage\App\Contracts\ContactMessageServiceInterface;
use Modules\ContactMessage\App\Http\Requests\Tenant\ContactMessages\UpdateContactStatusRequest;
use Modules\ContactMessage\App\resources\Tenant\ContactMessage\ContactMessageCollection;
use Modules\ContactMessage\App\resources\Tenant\ContactMessage\ContactMessageResource;

class ContactMessageController extends BaseController
{
    protected string $guard;

    protected array $_config = [];

    public function __construct(
        protected ContactMessageServiceInterface $contactMessageService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:contact-messages.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:contact-messages.update'])->only(['updateStatus']);
        $this->middleware(['tenantPermission:contact-messages.destroy'])->only(['destroy']);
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
            $request->only(['search', 'status', 'userId', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['user', 'updatedBy'];
    }

    protected function showWith(): array
    {
        return ['user', 'updatedBy', 'replies'];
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

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a "not found" message so it maps to 404, never 403 (Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $message = $this->contactMessageService->findOneById($id);

        if ((int) $message->tenant_id !== $this->resolvedTenantId()) {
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

    /**
     * Update the status (and optional feedback) of a contact message.
     */
    public function updateStatus(UpdateContactStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $this->contactMessageService->updateStatus($id, $request->validated());

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
