<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\ContactMessage\App\Contracts\ContactMessageServiceInterface;
use Modules\ContactMessage\App\resources\Admin\Reports\ContactMessageReportCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContactMessageReportController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected ContactMessageServiceInterface $contactMessageService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:reports.contact-messages.show'])->only(['index']);
        $this->middleware(['permission:reports.contact-messages.export'])->only(['export']);
    }

    /**
     * Display a paginated report of contact messages.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $filters = $request->only(['search', 'status', 'userId', 'tenantId', 'assignedToId', 'dateRange']);

            $data = $this->contactMessageService->getAll(
                filters: $filters,
                with: ['tenant', 'user', 'assignedTo', 'updatedBy'],
                perPage: (int) $request->get('per_page', 15),
            );

            return $this->successResponse(new ContactMessageReportCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Export the contact message report as an Excel download.
     */
    public function export(): JsonResponse|BinaryFileResponse
    {
        try {
            $result = $this->contactMessageService->export(request()->all(), 1000);

            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400,
                    );
                }

                return $this->successResponse(
                    $result['data'] ?? null,
                    $result['message'] ?? '',
                );
            }

            return $result;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
