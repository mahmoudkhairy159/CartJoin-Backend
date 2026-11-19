<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\MarketplaceOps\App\Contracts\OperationsServiceInterface;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Exceptions\OperationsException;
use Modules\MarketplaceOps\App\Http\Requests\OperationsRequest;
use Modules\MarketplaceOps\App\Http\Resources\OperationsQueueResource;
use Modules\MarketplaceOps\App\Http\Resources\ServiceCaseEventResource;
use Modules\MarketplaceOps\App\Http\Resources\ServiceCaseResource;
use Modules\MarketplaceOps\App\Http\Resources\ServicePolicyResource;

abstract class OperationsController extends Controller
{
    use ApiResponseTrait;

    protected const GUARD = '';

    protected const PERMISSION = '';

    protected const ACTOR = OperationsActorType::UNKNOWN;

    public function __construct(private readonly OperationsServiceInterface $service)
    {
        Auth::setDefaultDriver(static::GUARD);
        $this->middleware('auth:'.static::GUARD);
        $this->middleware(static::PERMISSION.':'.$this->permission('marketplace-operations.show'));
        foreach (['publish' => 'marketplace-policies.publish', 'accept' => 'marketplace-policies.accept', 'store' => 'marketplace-cases.create',
            'respond' => 'marketplace-cases.respond', 'review' => 'marketplace-cases.review', 'assign' => 'marketplace-cases.review'] as $method => $permission) {
            $this->middleware(static::PERMISSION.':'.$this->permission($permission))->only($method);
        }
    }

    public function summary(OperationsRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->service->summary($this->readContext($request)));
    }

    public function queue(OperationsRequest $request, string $key): JsonResponse
    {
        return $this->execute(function () use ($request, $key): array {
            if (in_array($key, ['payment-reconciliation', 'refund-reconciliation'], true)) {
                if (! $this->staff()) {
                    throw new ModelNotFoundException;
                }
                abort_unless($request->user(static::GUARD)?->hasPermission($key.'.show'), 403);
            }
            $page = $this->service->queue($this->readContext($request), $key, (int) $request->validated('per_page', 15));

            return ['items' => OperationsQueueResource::collection($page->items()), 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
                'generated_at' => now()->toIso8601String(), 'source' => $key];
        });
    }

    public function policies(): JsonResponse
    {
        return $this->execute(fn () => ServicePolicyResource::collection($this->service->policies($this->context())));
    }

    public function participants(OperationsRequest $request): JsonResponse
    {
        return $this->execute(function () use ($request): array {
            $page = $this->service->participants($this->context(), (string) $request->validated('search', ''), (int) $request->validated('per_page', 25));

            return ['items' => $page->items(), 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]];
        });
    }

    public function currentPolicy(): JsonResponse
    {
        return $this->execute(function (): array {
            $data = $this->service->currentPolicy($this->context());

            return ['policy' => $data['policy'] ? new ServicePolicyResource($data['policy']) : null,
                'acceptance' => $data['acceptance'] ? ['id' => $data['acceptance']->id, 'policy_id' => $data['acceptance']->policy_id, 'accepted_at' => $data['acceptance']->accepted_at->toIso8601String()] : null];
        });
    }

    public function publish(OperationsRequest $request): JsonResponse
    {
        return $this->execute(fn () => new ServicePolicyResource($this->service->publishPolicy($this->context(), $request->validated())), 201);
    }

    public function accept(OperationsRequest $request): JsonResponse
    {
        return $this->execute(function () use ($request): array {
            $receipt = $this->service->acceptPolicy($this->context(), (int) $request->validated('policy_id'), $request->validated('policy_hash'));

            return ['id' => $receipt->id, 'policy_id' => $receipt->policy_id, 'accepted_at' => $receipt->accepted_at->toIso8601String()];
        });
    }

    public function index(OperationsRequest $request): JsonResponse
    {
        return $this->execute(function () use ($request): array {
            $filters = $request->validated();
            if (isset($filters['case_status'])) {
                $filters['status'] = $filters['case_status'];
            }
            $page = $this->service->listCases($this->readContext($request), $filters, (int) ($filters['per_page'] ?? 15));

            return ['items' => $page->getCollection()->map(fn ($case) => (new ServiceCaseResource($case, $this->staff()))->resolve($request))->all(),
                'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]];
        });
    }

    public function show(OperationsRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ServiceCaseResource($this->service->showCase($this->context(), $id), $this->staff()));
    }

    public function events(OperationsRequest $request, int $id): JsonResponse
    {
        return $this->execute(function () use ($request, $id): array {
            $limit = (int) $request->validated('per_page', 50);
            $before = $request->validated('before_id');
            $events = $this->service->caseEvents($this->context(), $id, $before === null ? null : (int) $before, $limit);

            return ['items' => $events->map(fn ($event) => (new ServiceCaseEventResource($event, $this->staff()))->resolve($request))->all(),
                'next_before_id' => $events->count() === $limit ? $events->min('id') : null];
        });
    }

    public function reviewers(OperationsRequest $request, ?int $id = null): JsonResponse
    {
        return $this->execute(fn () => $this->service->reviewers($this->context(), $id)->map(fn ($owner) => ['id' => $owner->id, 'name' => $owner->name])->all());
    }

    public function store(OperationsRequest $request): JsonResponse
    {
        return $this->execute(fn () => new ServiceCaseResource($this->service->openCase($this->context(), $request->validated()), $this->staff()), 201);
    }

    public function respond(OperationsRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ServiceCaseResource($this->service->respond($this->context(), $id, $request->validated()), false));
    }

    public function review(OperationsRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ServiceCaseResource($this->service->review($this->context(), $id, $request->validated()), true));
    }

    public function assign(OperationsRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => new ServiceCaseResource($this->service->assign($this->context(), $id, $request->validated()), true));
    }

    private function context(): OperationsContext
    {
        $actor = Auth::guard(static::GUARD)->user() ?? throw new ModelNotFoundException;

        return new OperationsContext(static::ACTOR, (int) $actor->id,
            static::ACTOR === OperationsActorType::PLATFORM ? null : (app(TenantContextInterface::class)->id() ?? throw new ModelNotFoundException),
            static::ACTOR === OperationsActorType::VENDOR ? (int) $actor->vendor_id : null);
    }

    private function readContext(OperationsRequest $request): OperationsContext
    {
        $context = $this->context();
        $tenantId = $request->validated('tenantId');
        if ($context->actorType === OperationsActorType::PLATFORM && $tenantId !== null) {
            // Optional narrowing of a platform read; mutations still derive ownership from their saved case.
            return new OperationsContext(OperationsActorType::PLATFORM, $context->actorId, (int) $tenantId);
        }

        return $context;
    }

    private function staff(): bool
    {
        return static::ACTOR !== OperationsActorType::VENDOR;
    }

    private function permission(string $permission): string
    {
        return $this->staff() ? $permission : 'vendor.'.$permission;
    }

    private function execute(callable $action, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse($action(), '', $status);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('marketplaceops::app.errors.not_found'), 404);
        } catch (OperationsException $error) {
            return $this->errorResponse(['code' => $error->reason], $error->getMessage(), $error->getCode());
        } catch (ValidationException $error) {
            return $this->errorResponse($error->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }
}
