<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Http\Requests\User\NotificationIndexRequest;
use Modules\Notification\App\Http\Requests\User\TopicIndexRequest;
use Modules\Notification\App\Http\Requests\User\TopicSubscriptionRequest;
use Modules\Notification\App\Http\Requests\User\TopicUnsubscriptionRequest;
use Modules\Notification\App\resources\Shared\Notification\NotificationCollection;
use Modules\Notification\App\resources\Shared\Notification\NotificationResource;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Shared notification inbox + topic-subscription surface for the Tenant Admin
 * and Customer guards. Every read is scoped to the authenticated recipient by
 * (user_id, user_type), so a recipient can only ever see their own rows.
 */
abstract class BaseUserNotificationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(protected NotificationServiceInterface $notificationService)
    {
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

            $filters = array_intersect_key($validated, array_flip(['read', 'channel', 'status', 'category', 'search']));
            $userType = get_class($user);

            $notifications = $this->notificationService->getInbox(
                $user->id,
                $userType,
                $filters,
                (int) ($validated['per_page'] ?? 15)
            );

            return $this->successResponse(new NotificationCollection(
                $notifications,
                $this->notificationService->getInboxUnreadCount($user->id, $userType),
            ));
        } catch (Exception $e) {
            return $this->serverError($e, 'index');
        }
    }

    public function show(int $id)
    {
        try {
            $user = $this->user();

            $notification = $this->notificationService->findInboxNotification(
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
            return $this->serverError($e, 'show');
        }
    }

    public function markAsRead(int $id)
    {
        try {
            $user = $this->user();
            $userType = get_class($user);

            $marked = $this->notificationService->markInboxNotificationAsRead($id, $user->id, $userType);

            if (! $marked) {
                return $this->errorResponse(
                    [],
                    __('notification::app.notifications.not-found'),
                    404
                );
            }

            $notification = $this->notificationService->findInboxNotification($id, $user->id, $userType);

            if (! $notification) {
                return $this->errorResponse(
                    [],
                    __('notification::app.notifications.not-found'),
                    404
                );
            }

            return $this->successResponse(
                (new NotificationResource($notification))->resolve(request()) + [
                    'unread_count' => $this->notificationService->getInboxUnreadCount($user->id, $userType),
                ],
                __('notification::app.notifications.marked-as-read')
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'markAsRead');
        }
    }

    public function markAllAsRead()
    {
        try {
            $user = $this->user();
            $userType = get_class($user);

            $count = $this->notificationService->markInboxAsRead(
                $user->id,
                $userType
            );

            return $this->successResponse(
                [
                    'count' => $count,
                    'unread_count' => $this->notificationService->getInboxUnreadCount($user->id, $userType),
                ],
                __('notification::app.notifications.all-marked-as-read', ['count' => $count])
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'markAllAsRead');
        }
    }

    public function unreadCount()
    {
        try {
            $user = $this->user();

            return $this->successResponse([
                'unread_count' => $this->notificationService->getInboxUnreadCount($user->id, get_class($user)),
            ]);
        } catch (Exception $e) {
            return $this->serverError($e, 'unreadCount');
        }
    }

    public function dismiss(int $id)
    {
        try {
            $user = $this->user();
            $userType = get_class($user);

            if (! $this->notificationService->dismissInboxNotification($id, $user->id, $userType)) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            return $this->successResponse(
                ['unread_count' => $this->notificationService->getInboxUnreadCount($user->id, $userType)],
                __('notification::app.notifications.dismissed'),
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'dismiss');
        }
    }

    public function subscribe(TopicSubscriptionRequest $request)
    {
        try {
            $validated = $request->validated();

            $result = $this->notificationService->subscribe(
                $this->user(),
                $validated['topic_key'],
                $validated['channels'] ?? null
            );

            return $this->successResponse(
                $result,
                $result['was_already_subscribed']
                    ? __('notification::app.topics.already-subscribed')
                    : __('notification::app.topics.subscribed-successfully')
            );
        } catch (HttpExceptionInterface $e) {
            return $this->errorResponse([], __('notification::app.topics.not-found'), $e->getStatusCode());
        } catch (Exception $e) {
            return $this->serverError($e, 'subscribe');
        }
    }

    public function unsubscribe(TopicUnsubscriptionRequest $request)
    {
        try {
            $result = $this->notificationService->unsubscribe(
                $this->user(),
                $request->validated()['topic_key']
            );

            return $this->successResponse(
                $result,
                $result['was_subscribed']
                    ? __('notification::app.topics.unsubscribed-successfully')
                    : __('notification::app.topics.already-unsubscribed')
            );
        } catch (HttpExceptionInterface $e) {
            return $this->errorResponse([], __('notification::app.topics.not-found'), $e->getStatusCode());
        } catch (Exception $e) {
            return $this->serverError($e, 'unsubscribe');
        }
    }

    public function subscriptions()
    {
        try {
            return $this->successResponse([
                'items' => $this->notificationService->getUserSubscriptions($this->user()),
            ]);
        } catch (Exception $e) {
            return $this->serverError($e, 'subscriptions');
        }
    }

    public function topics(TopicIndexRequest $request)
    {
        try {
            return $this->successResponse([
                'items' => $this->notificationService->getActiveTopics($request->validated()),
            ]);
        } catch (Exception $e) {
            return $this->serverError($e, 'topics');
        }
    }

    /**
     * Log the failure server-side and return a generic 500. Exception
     * messages, file paths and stack traces are never sent to the client.
     */
    private function serverError(\Throwable $e, string $action)
    {
        Log::error(sprintf('%s notification %s failed: %s', $this->guard(), $action, $e->getMessage()), [
            'guard' => $this->guard(),
            'action' => $action,
            'exception' => $e,
        ]);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }
}
