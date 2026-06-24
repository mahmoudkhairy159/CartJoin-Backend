<?php

namespace Modules\Notification\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Http\Requests\User\NotificationIndexRequest;
use Modules\Notification\App\Http\Requests\User\TopicSubscriptionRequest;
use Modules\Notification\App\Http\Requests\User\TopicUnsubscriptionRequest;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationTopic;
use Modules\Notification\App\resources\Shared\Notification\NotificationCollection;
use Modules\Notification\App\resources\Shared\Notification\NotificationResource;

abstract class BaseUserNotificationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected NotificationRepositoryInterface $notificationRepository,
        protected NotificationServiceInterface $notificationService
    ) {
        Auth::setDefaultDriver($this->guard());
        $this->middleware('auth:'.$this->guard());
    }

    abstract protected function guard(): string;

    protected function user()
    {
        return auth($this->guard())->user();
    }

    public function index(NotificationIndexRequest $request)
    {
        try {
            $user = $this->user();
            $validated = $request->validated();

            $filters = array_intersect_key($validated, array_flip(['read', 'channel', 'status', 'search']));
            $perPage = $validated['per_page'] ?? 15;
            $notifications = $this->notificationRepository->getUserNotifications(
                $user->id,
                get_class($user),
                $filters,
                $perPage
            );

            return $this->successResponse(new NotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id)
    {
        try {
            $user = $this->user();

            $notification = $this->notificationRepository->findForUser(
                $id,
                $user->id,
                get_class($user)
            );

            if (! $notification) {
                return $this->errorResponse(
                    [],
                    __('notification::app.notifications.not-found'),
                    404
                );
            }

            return $this->successResponse(
                (new NotificationResource($notification))->resolve(request())
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function markAsRead(int $id)
    {
        try {
            $user = $this->user();
            $userType = get_class($user);

            $marked = $this->notificationRepository->markAsReadForUser($id, $user->id, $userType);

            if (! $marked) {
                return $this->errorResponse(
                    [],
                    __('notification::app.notifications.not-found'),
                    404
                );
            }

            $notification = $this->notificationRepository->findForUser($id, $user->id, $userType);

            if (! $notification) {
                return $this->errorResponse(
                    [],
                    __('notification::app.notifications.not-found'),
                    404
                );
            }

            return $this->successResponse(
                (new NotificationResource($notification))->resolve(request()),
                __('notification::app.notifications.marked-as-read')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function markAllAsRead()
    {
        try {
            $user = $this->user();

            $count = $this->notificationRepository->markAllAsRead(
                $user->id,
                get_class($user)
            );

            return $this->successResponse(
                ['count' => $count],
                __('notification::app.notifications.all-marked-as-read', ['count' => $count])
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function subscribe(TopicSubscriptionRequest $request)
    {
        try {
            $user = $this->user();
            $validated = $request->validated();

            $topicKey = $validated['topic_key'];
            $channels = $validated['channels'] ?? null;

            $wasSubscribed = $this->notificationService->isSubscribedToTopic($user, $topicKey);
            $this->notificationService->subscribeToTopic($user, $topicKey, $channels);

            $topic = NotificationTopic::where('key', $topicKey)->first();
            $subscription = NotificationSubscription::where('subscriber_id', $user->id)
                ->where('subscriber_type', get_class($user))
                ->where('topic_id', $topic?->id)
                ->first();

            return $this->successResponse(
                [
                    'topic_key' => $topicKey,
                    'channels' => $subscription?->channels ?? $channels,
                    'was_already_subscribed' => $wasSubscribed,
                ],
                $wasSubscribed
                    ? __('notification::app.topics.already-subscribed')
                    : __('notification::app.topics.subscribed-successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function unsubscribe(TopicUnsubscriptionRequest $request)
    {
        try {
            $user = $this->user();
            $validated = $request->validated();
            $topicKey = $validated['topic_key'];

            $wasSubscribed = $this->notificationService->isSubscribedToTopic($user, $topicKey);
            $this->notificationService->unsubscribeFromTopic($user, $topicKey);

            return $this->successResponse(
                [
                    'topic_key' => $topicKey,
                    'was_subscribed' => $wasSubscribed,
                ],
                $wasSubscribed
                    ? __('notification::app.topics.unsubscribed-successfully')
                    : __('notification::app.topics.already-unsubscribed')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function subscriptions()
    {
        try {
            $user = $this->user();

            $subscriptions = $this->notificationService->getUserSubscriptions($user);

            return $this->successResponse(['items' => $subscriptions]);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function topics(Request $request)
    {
        try {
            $validated = $request->validate([
                'type' => ['nullable', 'string', 'max:191'],
                'search' => ['nullable', 'string', 'max:255'],
            ]);

            $query = NotificationTopic::query()->where('is_active', true);

            if (! empty($validated['type'])) {
                $query->where('type', $validated['type']);
            }

            if (! empty($validated['search'])) {
                $term = '%'.mb_strtolower($validated['search']).'%';
                $query->whereRaw('LOWER(name) LIKE ?', [$term]);
            }

            $topics = $query
                ->orderBy('name')
                ->get([
                    'id',
                    'key',
                    'name',
                    'description',
                    'type',
                    'identifier',
                    'is_system',
                    'metadata',
                ])
                ->map(function ($topic) {
                    return [
                        'id' => $topic->id,
                        'key' => $topic->key,
                        'name' => $topic->name,
                        'description' => $topic->description,
                        'type' => $topic->type,
                        'identifier' => $topic->identifier,
                        'is_system' => (bool) $topic->is_system,
                        'metadata' => $topic->metadata ?? [],
                    ];
                })
                ->values()
                ->all();

            return $this->successResponse(['items' => $topics]);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
