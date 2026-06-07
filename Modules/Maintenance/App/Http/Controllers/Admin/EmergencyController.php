<?php

namespace Modules\Maintenance\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\EmergencyInterface;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Http\Requests\Admin\Emergency\UpdateEmergencyRequest;
use Modules\Maintenance\App\resources\Admin\Emergency\EmergencyCollection;
use Modules\Maintenance\App\resources\Admin\Emergency\EmergencyResource;

class EmergencyController extends Controller
{
    use ApiResponseTrait;

    protected EmergencyInterface $emergencyService;

    protected string $guard = 'admin-api';

    protected $_config;

    public function __construct(EmergencyInterface $emergencyService)
    {
        $this->emergencyService = $emergencyService;
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:emergencies.show'])->only(['index', 'show']);
        $this->middleware(['permission:emergencies.assign_service_center|emergencies.assign_supporter'])->only(['update']);
        $this->middleware(['permission:emergencies.export'])->only(['exportEmergencies']);
    }

    public function index(Request $request)
    {
        try {
            $filters = $request->all();
            $with = ['driver.license', 'vehicle', 'trip', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'reviewedBy'];
            $selected = [];
            $perPage = $request->integer('per_page', 15);
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');

            $emergencies = $this->emergencyService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new EmergencyCollection($emergencies));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id)
    {
        try {
            $with = ['driver.license', 'vehicle', 'trip', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'reviewedBy'];

            $emergency = $this->emergencyService->find(
                $id,
                $with
            );
            if (! $emergency) {
                return $this->errorResponse([], __('maintenance::app.emergency.not-found'), 404);
            }

            // Auto-acknowledge when admin views the emergency (if still OPEN)
            if ($emergency->status->value === EmergencyStatus::OPEN->value) {
                $admin = Auth::user();
                $emergency = $this->emergencyService->acknowledge($id, (int) $admin->id);
                $emergency->load($with);
            }

            return $this->successResponse(new EmergencyResource($emergency));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateEmergencyRequest $request, int $id)
    {
        try {
            $admin = Auth::user();
            $data = $request->validated();
            $data['reviewed_by'] = $admin->id;

            // Determine which action to take
            if ($request->hasServiceCenter()) {
                // Assign service center (will auto-resolve after assignment)
                $emergency = $this->emergencyService->assignServiceCenter($id, $data);
                $message = __('maintenance::app.emergency.service_center_assigned-successfully');
            } elseif ($request->hasSupporter()) {
                // Assign supporter (will auto-resolve after assignment)
                $emergency = $this->emergencyService->assignSupporter($id, $data);
                $message = __('maintenance::app.emergency.supporter_assigned-successfully');
            } else {
                return $this->errorResponse(
                    [__('maintenance::app.validation.validation_error')],
                    __('maintenance::app.emergency.no_action_provided'),
                    422
                );
            }

            return $this->successResponse(
                new EmergencyResource($emergency->fresh(['driver', 'vehicle', 'trip', 'serviceCenter', 'replacementDriver', 'replacementVehicle', 'reviewedBy'])),
                $message
            );
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.emergency.not-found'),
                404
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.updated-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.updated-failed'),
                500
            );
        }
    }

    public function resolve(int $id)
    {
        try {
            $admin = Auth::user();
            $emergency = $this->emergencyService->resolve($id, (int) $admin->id);

            return $this->successResponse(new EmergencyResource($emergency));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [],
                __('maintenance::app.emergency.not-found'),
                404
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.resolved-failed'),
                422
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('maintenance::app.emergency.resolved-failed'),
                500
            );
        }
    }

    public function exportEmergencies(Request $request)
    {
        try {
            $result = $this->emergencyService->export(
                $request->all(),
                1000
            );

            if (is_array($result)) {
                if (isset($result['success']) && ! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'] ?? [],
                    $result['message'] ?? __('maintenance::app.emergency.exported-successfully')
                );
            }

            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
