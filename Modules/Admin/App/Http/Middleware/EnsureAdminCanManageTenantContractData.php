<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Admin\App\Services\AdminTenantContractAccessService;
use Modules\Tenant\App\Models\TenantContract;
use Modules\TenantRoute\App\Models\RouteShift;
use Modules\TenantRoute\App\Models\TenantRoute;
use Modules\Trip\App\Models\Trip;
use Modules\Trip\App\Models\TripPassenger;
use Modules\Trip\App\Models\TripRequest;
use Modules\User\App\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to ensure admin users can only manage data for tenant contracts they supervise.
 *
 * This middleware enforces contract-level access control for restricted admins
 * (those with can_control_any_contract = false). It validates that the admin
 * has supervisor access to the tenant contract associated with the request.
 *
 * The middleware uses a route/action map to resolve contract IDs from various
 * request patterns including direct tenant_contract_id, parent model IDs, and
 * route-bound model IDs.
 *
 * @see AdminTenantContractAccessService
 */
class EnsureAdminCanManageTenantContractData
{
    /**
     * Map of route action names to contract resolution strategies.
     *
     * Each entry defines how to resolve the tenant contract ID for a specific
     * controller action. The 'strategy' key determines the resolution method:
     *
     * - 'input': Read tenant_contract_id directly from request input
     * - 'parent': Resolve via a parent model (e.g., trip_id -> Trip.tenant_contract_id)
     * - 'model': Load the target model by ID and extract tenant_contract_id
     * - 'deny': Always deny access (used for actions restricted admins cannot perform)
     * - 'custom': Use a custom resolution callback
     *
     * @var array<string, array{strategy: string, model?: class-string<Model>, input_key?: string, relation?: string}>
     */
    private const ROUTE_ACTION_MAP = [

        'Modules\Tenant\App\Http\Controllers\Admin\TenantContractController@update' => [
            'strategy' => 'model',
            'model' => TenantContract::class,
            'column' => 'id',
        ],
        'Modules\Tenant\App\Http\Controllers\Admin\TenantContractController@destroy' => [
            'strategy' => 'model',
            'model' => TenantContract::class,
            'column' => 'id',
        ],

        // Tenant Routes
        'Modules\TenantRoute\App\Http\Controllers\Admin\TenantRouteController@store' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\TenantRouteController@update' => [
            'strategy' => 'model',
            'model' => TenantRoute::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\TenantRouteController@destroy' => [
            'strategy' => 'model',
            'model' => TenantRoute::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\TenantRouteController@importTenantRoutes' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true, // Import may validate rows individually
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\TenantRouteController@validateImportTenantRoutes' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],

        // Route Shifts
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftController@store' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftController@update' => [
            'strategy' => 'model',
            'model' => RouteShift::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftController@destroy' => [
            'strategy' => 'model',
            'model' => RouteShift::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftController@importRouteShifts' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftController@validateImportRouteShifts' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],

        // Route Shift Passengers - contract inherited from route_shift
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftPassengerController@store' => [
            'strategy' => 'parent',
            'parent_model' => RouteShift::class,
            'parent_input_key' => 'route_shift_id',
            'parent_column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftPassengerController@update' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\TenantRoute\App\Models\RouteShiftPassenger::class,
            'relation' => 'routeShift',
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftPassengerController@destroy' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\TenantRoute\App\Models\RouteShiftPassenger::class,
            'relation' => 'routeShift',
            'column' => 'tenant_contract_id',
        ],

        // Route Shift Reroute Requests - contract inherited from old_route_shift
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftRerouteRequestController@approve' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\TenantRoute\App\Models\RouteShiftRerouteRequest::class,
            'relation' => 'oldRouteShift',
            'column' => 'tenant_contract_id',
        ],
        'Modules\TenantRoute\App\Http\Controllers\Admin\RouteShiftRerouteRequestController@reject' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\TenantRoute\App\Models\RouteShiftRerouteRequest::class,
            'relation' => 'oldRouteShift',
            'column' => 'tenant_contract_id',
        ],

        // Users
        'Modules\User\App\Http\Controllers\Admin\UserController@store' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@update' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@destroy' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@toggleStatus' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@restoreUserAccount' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@assignParent' => [
            'strategy' => 'custom',
            'callback' => 'resolveUserFromChildId',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@createAndAssignParent' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
            'input_key' => 'childId',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@removeParent' => [
            'strategy' => 'model',
            'model' => User::class,
            'column' => 'tenant_contract_id',
            'input_key' => 'childId',
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@importUsers' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\User\App\Http\Controllers\Admin\UserController@validateImportUsers' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],

        // Trips
        'Modules\Trip\App\Http\Controllers\Admin\TripController@store' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@update' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@updateDynamicOrSpecialTrip' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@cancel' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@approve' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@disapprove' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@splitTrip' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
            'route_param' => 'trip',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@destroy' => [
            'strategy' => 'model',
            'model' => Trip::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@generateTrips' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true, // May derive from other params
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@importTrips' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripController@validateImportTrips' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],

        // Trip Passengers - contract inherited from trip
        'Modules\Trip\App\Http\Controllers\Admin\TripPassengerController@store' => [
            'strategy' => 'parent',
            'parent_model' => Trip::class,
            'parent_input_key' => 'trip_id',
            'parent_column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripPassengerController@update' => [
            'strategy' => 'model_with_parent',
            'model' => TripPassenger::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripPassengerController@approveReplacement' => [
            'strategy' => 'model_with_parent',
            'model' => TripPassenger::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripPassengerController@rejectReplacement' => [
            'strategy' => 'model_with_parent',
            'model' => TripPassenger::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripPassengerController@destroy' => [
            'strategy' => 'model_with_parent',
            'model' => TripPassenger::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],

        // Trip Feedbacks - contract inherited from trip
        'Modules\Trip\App\Http\Controllers\Admin\TripFeedbackController@reviewFeedback' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\Trip\App\Models\TripFeedback::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripFeedbackController@destroy' => [
            'strategy' => 'model_with_parent',
            'model' => \Modules\Trip\App\Models\TripFeedback::class,
            'relation' => 'trip',
            'column' => 'tenant_contract_id',
        ],

        // Trip Requests
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@store' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@update' => [
            'strategy' => 'model',
            'model' => TripRequest::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@approve' => [
            'strategy' => 'model',
            'model' => TripRequest::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@reject' => [
            'strategy' => 'model',
            'model' => TripRequest::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@cancel' => [
            'strategy' => 'model',
            'model' => TripRequest::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@destroy' => [
            'strategy' => 'model',
            'model' => TripRequest::class,
            'column' => 'tenant_contract_id',
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@importSpecialTripRequests' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@validateImportSpecialTripRequests' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@importDynamicTripRequests' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
        'Modules\Trip\App\Http\Controllers\Admin\TripRequestController@validateImportDynamicTripRequests' => [
            'strategy' => 'input',
            'input_key' => 'tenant_contract_id',
            'allow_null' => true,
        ],
    ];

    public function __construct(private readonly AdminTenantContractAccessService $accessService) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Unrestricted admins bypass all checks
        if ($this->accessService->canControlAnyContract()) {
            return $next($request);
        }

        $action = $request->route()->getActionName();
        $config = self::ROUTE_ACTION_MAP[$action] ?? null;

        // If no config found, fail closed for restricted admins
        if ($config === null) {
            return $this->forbiddenResponse('route_not_configured_for_contract_access');
        }

        $contractId = $this->resolveContractId($request, $config);

        // Check access
        if (! $this->accessService->canAccessContractId($contractId)) {
            return $this->forbiddenResponse('contract_not_supervised');
        }

        return $next($request);
    }

    /**
     * Resolve the tenant contract ID based on the configuration strategy.
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveContractId(Request $request, array $config): ?int
    {
        $strategy = $config['strategy'];

        return match ($strategy) {
            'deny' => null, // Will fail access check
            'input' => $this->resolveFromInput($request, $config),
            'parent' => $this->resolveFromParent($request, $config),
            'model' => $this->resolveFromModel($request, $config),
            'model_with_parent' => $this->resolveFromModelWithParent($request, $config),
            'custom' => $this->resolveFromCustomCallback($request, $config),
            default => null,
        };
    }

    /**
     * Resolve contract ID from direct input.
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveFromInput(Request $request, array $config): ?int
    {
        $inputKey = $config['input_key'] ?? 'tenant_contract_id';
        $value = $request->input($inputKey);

        if ($value === null && ($config['allow_null'] ?? false)) {
            // For imports/validation, return null to allow null through
            // The import processor must validate individual rows
            return null;
        }

        return $value !== null ? (int) $value : null;
    }

    /**
     * Resolve contract ID from a parent model.
     *
     * Example: trip_id in request -> load Trip -> get tenant_contract_id
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveFromParent(Request $request, array $config): ?int
    {
        $parentModelClass = $config['parent_model'];
        $parentInputKey = $config['parent_input_key'];
        $parentColumn = $config['parent_column'] ?? 'tenant_contract_id';

        $parentId = $request->input($parentInputKey);

        if ($parentId === null) {
            return null;
        }

        // Load parent without global scope to check existence
        /** @var Model|null $parent */
        $parent = $parentModelClass::withoutAdminTenantContractScope()
            ->find($parentId);

        if ($parent === null) {
            return null;
        }

        return $parent->{$parentColumn} !== null ? (int) $parent->{$parentColumn} : null;
    }

    /**
     * Resolve contract ID from the target model itself.
     *
     * Example: PUT /trips/{id} -> load Trip by route id param -> get tenant_contract_id
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveFromModel(Request $request, array $config): ?int
    {
        $modelClass = $config['model'];
        $column = $config['column'] ?? 'tenant_contract_id';
        $routeParam = $config['route_param'] ?? 'id';
        $inputKey = $config['input_key'] ?? null;

        // Get the model ID from route param or input
        if ($inputKey !== null) {
            $modelId = $request->route($inputKey) ?? $request->input($inputKey);
        } else {
            $modelId = $request->route($routeParam);
        }

        if ($modelId === null) {
            return null;
        }

        // Load model without global scope
        /** @var Model|null $model */
        $model = $modelClass::withoutAdminTenantContractScope()
            ->find($modelId);

        if ($model === null) {
            return null;
        }

        // For TenantContract model itself, the column is 'id'
        if ($column === 'id' && $model instanceof TenantContract) {
            return (int) $model->id;
        }

        return $model->{$column} !== null ? (int) $model->{$column} : null;
    }

    /**
     * Resolve contract ID from a model that has a parent relationship.
     *
     * Example: TripPassenger -> belongsTo Trip -> get tenant_contract_id
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveFromModelWithParent(Request $request, array $config): ?int
    {
        $modelClass = $config['model'];
        $relation = $config['relation'];
        $column = $config['column'] ?? 'tenant_contract_id';
        $routeParam = $config['route_param'] ?? 'id';

        $modelId = $request->route($routeParam);

        if ($modelId === null) {
            return null;
        }

        // Load model with relation, without global scope
        /** @var Model|null $model */
        $model = $modelClass::withoutAdminTenantContractScope()
            ->with($relation)
            ->find($modelId);

        if ($model === null) {
            return null;
        }

        $related = $model->{$relation};

        if ($related === null) {
            return null;
        }

        return $related->{$column} !== null ? (int) $related->{$column} : null;
    }

    /**
     * Resolve using a custom callback method.
     *
     * @param  array<string, mixed>  $config
     */
    private function resolveFromCustomCallback(Request $request, array $config): ?int
    {
        $callback = $config['callback'] ?? null;

        if ($callback === null || ! method_exists($this, $callback)) {
            return null;
        }

        return $this->{$callback}($request);
    }

    /**
     * Custom resolver for UserController@assignParent.
     * Resolves the child user's tenant_contract_id.
     */
    private function resolveUserFromChildId(Request $request): ?int
    {
        $childId = $request->input('child_id');

        if ($childId === null) {
            return null;
        }

        $child = User::withoutAdminTenantContractScope()
            ->find($childId);

        if ($child === null) {
            return null;
        }

        return $child->tenant_contract_id !== null ? (int) $child->tenant_contract_id : null;
    }

    /**
     * Return a standardized forbidden response.
     */
    private function forbiddenResponse(string $reason): Response
    {
        $content = json_encode([
            'success' => false,
            'message' => 'Forbidden',
            'reason' => $reason,
            'statusCode' => 403,
        ]);

        return new Response($content, 403, ['Content-Type' => 'application/json']);
    }
}
