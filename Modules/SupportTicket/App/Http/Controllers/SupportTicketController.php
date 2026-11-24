<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Http\Requests\SupportTicketActionRequest;
use Modules\SupportTicket\App\Http\Requests\SupportTicketConversationRequest;
use Modules\SupportTicket\App\Models\SupportTicket;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class SupportTicketController extends Controller
{
    use ApiResponseTrait;

    protected const GUARD = '';

    protected const RESOURCE = '';

    protected const COLLECTION = '';

    protected const FILTERS = ['search', 'status', 'priority', 'topic', 'orderId', 'dateRange'];

    protected const STAFF_FILTERS = [...self::FILTERS, 'creatorType', 'creatorId', 'assignedType', 'assignedId', 'unassigned', 'slaOverdue'];

    public function __construct(protected readonly SupportTicketServiceInterface $service)
    {
        $this->middleware('auth:'.static::GUARD);
        if (static::GUARD !== 'user-api') {
            $permission = static::GUARD === 'admin-api' ? 'permission' : 'tenantPermission';
            $this->middleware($permission.':support-tickets.show')->only(['index', 'show', 'markRead', 'reply', 'transition', 'assign', 'escalate', 'download', 'downloadImage', 'routeLegacy']);
            $this->middleware($permission.':support-tickets.update')->only(['update', 'routeLegacy']);
            $this->middleware($permission.':support-tickets.export')->only(['export']);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $sortBy = $request->query('sort_by', $request->query('sortBy'));
        $sortDirection = $request->query('sort_direction', $request->query('sortDirection'));
        $tickets = $this->service->search($this->actor($request), $request->only(static::FILTERS),
            (int) $request->query('per_page', 15), is_string($sortBy) ? $sortBy : null, is_string($sortDirection) ? $sortDirection : 'desc');
        $collection = static::COLLECTION;

        return $this->successResponse(new $collection($tickets))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->result($this->service->get($this->actor($request), $id));
    }

    public function markRead(SupportTicketActionRequest $request, int $id): JsonResponse
    {
        $this->service->markRead($this->actor($request), $id, (int) $request->validated('last_message_id'));

        return $this->successResponse(true)->header('Cache-Control', 'private, no-store');
    }

    public function reply(SupportTicketConversationRequest $request, int $id): JsonResponse
    {
        return $this->mutate($request, $id, 'reply', 201);
    }

    public function transition(SupportTicketActionRequest $request, int $id): JsonResponse
    {
        return $this->mutate($request, $id, 'transition');
    }

    public function assign(SupportTicketActionRequest $request, int $id): JsonResponse
    {
        return $this->mutate($request, $id, 'assign');
    }

    public function escalate(SupportTicketActionRequest $request, int $id): JsonResponse
    {
        return $this->mutate($request, $id, 'escalate');
    }

    private function mutate(SupportTicketActionRequest|SupportTicketConversationRequest $request, int $id, string $action, int $status = 200): JsonResponse
    {
        $actor = $this->actor($request);
        if (static::GUARD !== 'user-api') {
            abort_unless($actor->hasPermission('support-tickets.'.$action) || $actor->hasPermission('support-tickets.update'),
                403, __('basemodule::app.unauthorized'));
        }

        return $this->result($this->service->change($actor, $id, $request->validated(), $action), $status);
    }

    public function download(Request $request, int $id, int $attachmentId): StreamedResponse
    {
        return $this->service->download($this->actor($request), $id, $attachmentId);
    }

    public function downloadImage(Request $request, int $id): StreamedResponse
    {
        return $this->service->download($this->actor($request), $id, null);
    }

    protected function actor(Request $request): Model
    {
        return $request->user(static::GUARD);
    }

    protected function result(SupportTicket $ticket, int $status = 200): JsonResponse
    {
        $resource = static::RESOURCE;

        return $this->successResponse(new $resource($ticket), statusCode: $status)->header('Cache-Control', 'private, no-store');
    }
}
