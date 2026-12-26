<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Http\Requests\Admin\NotificationAudienceSegmentRequest;
use Modules\Notification\App\Http\Requests\Admin\NotificationCampaignScheduleRequest;
use Modules\Notification\App\Http\Requests\Admin\SendNotificationRequest;
use Modules\Notification\App\Http\Requests\ListCampaignsRequest;
use Modules\Notification\App\Http\Resources\NotificationCampaignResource;
use Modules\Notification\App\Models\NotificationCampaign;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class NotificationCampaignController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly NotificationCampaignServiceInterface $campaigns,
        private readonly NotificationServiceInterface $notifications,
    ) {}

    public function index(ListCampaignsRequest $request): JsonResponse
    {
        return $this->respond(fn () => NotificationCampaignResource::collection(
            $this->campaigns->list($this->operator($request), (int) $request->validated('per_page', 15)),
        ));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->respond(function () use ($request, $id): array {
            $campaign = $this->campaigns->find($this->operator($request), $id);

            return $this->resource($campaign, $request) + [
                'delivery_counts' => $this->campaigns->overview($campaign),
            ];
        });
    }

    public function preview(SendNotificationRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->campaigns->preview($this->operator($request), $request->validated()));
    }

    public function test(SendNotificationRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $operator = $this->operator($request);
            $preview = $this->campaigns->preview($operator, $request->validated());
            $copy = $preview['translations'];
            foreach ($copy as $locale => &$translation) {
                $translation['title'] = __('notification::campaign.preview', [], $locale).' · '.$translation['title'];
            }
            unset($translation);
            $first = reset($copy);
            $this->notifications->sendToUser($operator, $first['title'], $first['message'], ['database'], [
                'translations' => $copy,
            ]);

            return ['queued' => true, 'channel' => 'database'];
        }, 202);
    }

    public function store(SendNotificationRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->resource(
            $this->campaigns->create($this->operator($request), $request->validated(), $this->requestKey($request)),
            $request,
        ), 201);
    }

    public function update(SendNotificationRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->resource(
            $this->campaigns->update($this->operator($request), $id, $request->validated()),
            $request,
        ));
    }

    public function send(Request $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->resource(
            $this->campaigns->schedule($this->operator($request), $id, null),
            $request,
        ), 202);
    }

    public function schedule(NotificationCampaignScheduleRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->resource($this->campaigns->schedule(
            $this->operator($request), $id, Carbon::parse($request->validated('scheduled_at')),
        ), $request));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->resource($this->campaigns->cancel($this->operator($request), $id), $request));
    }

    public function segments(Request $request): JsonResponse
    {
        return $this->respond(fn () => ['items' => $this->campaigns->segments($this->operator($request))]);
    }

    public function storeSegment(NotificationAudienceSegmentRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->campaigns->saveSegment($this->operator($request), $request->validated()), 201);
    }

    private function operator(Request $request): Model
    {
        $guard = $request->routeIs('admin-api.*') ? 'admin-api' : 'tenant-api';

        return $request->user($guard);
    }

    private function resource(NotificationCampaign $campaign, Request $request): array
    {
        return (new NotificationCampaignResource($campaign))->resolve($request) + [
            'channel_availability' => $this->campaigns->channelAvailability($campaign),
            'schedule_timezone' => $this->campaigns->scheduleTimezone($campaign),
        ];
    }

    private function requestKey(Request $request): ?string
    {
        $value = $request->header('Idempotency-Key');
        abort_if($value !== null && ! preg_match('/^[a-zA-Z0-9_.:-]{8,120}$/D', $value), 422);

        return $value;
    }

    private function respond(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse($operation(), '', $status);
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
        } catch (HttpExceptionInterface $error) {
            return $this->errorResponse([], $error->getMessage() ?: __('basemodule::app.something-went-wrong'), $error->getStatusCode());
        }
    }
}
