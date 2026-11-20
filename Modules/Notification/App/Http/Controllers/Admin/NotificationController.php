<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\JsonFormData;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Http\Requests\Admin\MarkAllAsReadRequest;
use Modules\Notification\App\Http\Requests\Admin\SendNotificationRequest;
use Modules\Notification\App\Http\Requests\Admin\UpdateNotificationRequest;
use Modules\Notification\App\resources\Admin\Notification\NotificationCollection;
use Modules\Notification\App\resources\Admin\Notification\NotificationResource;
use Modules\Notification\App\resources\Shared\Notification\NotificationCollection as SharedNotificationCollection;
use Modules\User\App\Models\User;

class NotificationController extends Controller
{
    use ApiResponseTrait;

    /**
     * The admin listing only surfaces in-app notifications; email/sms/fcm rows
     * are delivery artefacts of the same message, not separate list entries.
     */
    private const IN_APP_CHANNEL = 'database';

    /** Delivery directives retain the existing request normalization. */
    private const DELIVERY_KEYS = [
        '_notification_tenant_id', '_original_fcm_tokens', 'delivery_mode', 'is_broadcast', 'message',
        'notification_id', 'preferred_locale',
        'replacements', 'reply_to', 'resend_from_notification_id', 'title', 'to', 'topic_id',
        'translations', 'type', 'user_id', 'user_type',
    ];

    protected string $guard;

    public function __construct(protected NotificationServiceInterface $notificationService)
    {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:notifications.show'])->only(['index', 'show', 'statistics']);
        $this->middleware(['permission:notifications.update'])->only(['update', 'markAsRead', 'markAllAsRead']);
        $this->middleware(['permission:notifications.destroy'])->only(['destroy']);
        $this->middleware(['permission:notifications.send'])->only(['sendNotification']);
        $this->middleware(['permission:notifications.resend'])->only(['reSendNotification']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $filters = array_merge($request->all(), ['channel' => self::IN_APP_CHANNEL]);

            $with = ['translations', 'user', 'topic', 'users', 'users.user'];

            // Customers are tenant-bound, so their listing rows carry the tenant.
            // Admin/TenantAdmin recipients have no extra relation to load.
            if (($filters['user_type'] ?? null) === User::class) {
                $with[] = 'user.tenant';
                $with[] = 'users.user.tenant';
            }

            $notifications = $this->notificationService->listNotifications(
                $filters,
                $with,
                [],
                ['users'],
                (int) $request->get('per_page', 15)
            );

            return $this->successResponse(new NotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->serverError($e, 'index');
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(Request $request, int $id)
    {
        try {
            $notification = $this->notificationService->getNotification(
                $id,
                ['user', 'topic', 'users', 'users.user']
            );

            if (! $notification) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            $admin = $request->user($this->guard);
            $resource = new NotificationResource($notification);
            if ($request->boolean('include_data')
                && $admin instanceof Admin
                && $admin->hasPermission('notifications.update')) {
                $resource->withEditableData();
            }

            return $this->successResponse($resource);
        } catch (Exception $e) {
            return $this->serverError($e, 'show');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateNotificationRequest $request, int $id)
    {
        try {
            $validated = $request->validated();
            $translations = $validated['translations'] ?? [];
            unset($validated['translations']);
            if (isset($validated['data'])) {
                $validated['data'] = $this->restorePayload($request, $validated['data']);
            }

            $notification = $this->notificationService->updateNotification(
                $id,
                $validated,
                $translations,
                ['user', 'topic']
            );

            if (! $notification) {
                return $this->errorResponse([], __('notification::app.notifications.updated-failed'), 400);
            }

            return $this->successResponse(
                new NotificationResource($notification),
                __('notification::app.notifications.updated-successfully')
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'update');
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id)
    {
        try {
            if (! $this->notificationService->deleteNotification($id)) {
                return $this->errorResponse([], __('notification::app.notifications.deleted-failed'), 400);
            }

            return $this->messageResponse(
                __('notification::app.notifications.deleted-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'destroy');
        }
    }

    /**
     * Mark notification as read.
     */
    public function markAsRead(int $id)
    {
        try {
            $notification = $this->notificationService->markNotificationAsRead($id, ['user']);

            if (! $notification) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            return $this->successResponse(
                new NotificationResource($notification),
                __('notification::app.notifications.marked-as-read')
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'markAsRead');
        }
    }

    /**
     * Mark all notifications as read for a given recipient.
     */
    public function markAllAsRead(MarkAllAsReadRequest $request)
    {
        try {
            $validated = $request->validated();

            $count = $this->notificationService->markInboxAsRead(
                $validated['user_id'],
                $validated['user_type'] ?? null
            );

            return $this->successResponse(
                ['count' => $count],
                __('notification::app.notifications.all-marked-as-read', ['count' => $count])
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'markAllAsRead');
        }
    }

    /**
     * Get notification statistics (one aggregate query — see REQ-024-003).
     */
    public function statistics()
    {
        try {
            return $this->successResponse($this->notificationService->getStatistics());
        } catch (Exception $e) {
            return $this->serverError($e, 'statistics');
        }
    }

    /**
     * Send a notification to a whole user type or to specific recipients.
     */
    public function sendNotification(SendNotificationRequest $request)
    {
        try {
            $validated = $request->validated();

            $notificationType = isset($validated['type'])
                ? NotificationType::tryFrom($validated['type'])
                : null;

            $translations = $validated['translations'] ?? [];
            [$title, $message] = $this->resolveTitleAndMessage(
                $validated['title'] ?? '',
                $validated['message'] ?? '',
                $translations
            );

            $data = (array) $this->restorePayload($request, $validated['data'] ?? []);
            if (! empty($translations)) {
                $data['translations'] = $translations;
            }

            $result = $this->notificationService->sendNotificationByUserType(
                (string) $validated['user_type'],
                $validated['user_ids'] ?? null,
                $title,
                $message,
                $validated['channels'] ?? [self::IN_APP_CHANNEL, 'fcm'],
                $notificationType,
                $data
            );

            return $this->successResponse(
                $result,
                __('notification::app.notifications.sent-successfully', ['count' => $result['recipients_count']])
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse(
                ['user_type' => NotificationUserType::label((int) $request->input('user_type'))],
                __('notification::app.notifications.invalid-user-type'),
                400
            );
        } catch (\RuntimeException $e) {
            return $this->handleSendRuntimeError($e, (int) $request->input('user_type'));
        } catch (Exception $e) {
            return $this->serverError($e, 'sendNotification');
        }
    }

    /**
     * Resend a failed or pending notification.
     */
    public function reSendNotification(Request $request, int $id)
    {
        try {
            $result = $this->notificationService->resendNotificationById(
                $id,
                $request->input('locale')
            );

            if ($result === null) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            return $this->successResponse(
                $result,
                __('notification::app.notifications.resent-successfully')
            );
        } catch (Exception $e) {
            // The service throws with an actionable, non-sensitive reason
            // (wrong status, missing title/message, no failed recipients).
            return $this->errorResponse([], $e->getMessage(), 422);
        }
    }

    /**
     * The authenticated admin's own notification inbox.
     */
    public function myIndex(Request $request)
    {
        try {
            $notifications = $this->notificationService->getInbox(
                Auth::guard($this->guard)->id(),
                Admin::class,
                ['channel' => self::IN_APP_CHANNEL],
                (int) $request->get('per_page', 15)
            );

            return $this->successResponse(new SharedNotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->serverError($e, 'myIndex');
        }
    }

    public function myMarkAsRead(int $id)
    {
        try {
            $marked = $this->notificationService->markInboxNotificationAsRead(
                $id,
                Auth::guard($this->guard)->id(),
                Admin::class
            );

            if (! $marked) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            return $this->successResponse([], __('notification::app.notifications.marked-as-read'));
        } catch (Exception $e) {
            return $this->serverError($e, 'myMarkAsRead');
        }
    }

    public function myMarkAllAsRead()
    {
        try {
            $count = $this->notificationService->markInboxAsRead(
                Auth::guard($this->guard)->id(),
                Admin::class
            );

            return $this->successResponse(
                ['count' => $count],
                __('notification::app.notifications.all-marked-as-read', ['count' => $count])
            );
        } catch (Exception $e) {
            return $this->serverError($e, 'myMarkAllAsRead');
        }
    }

    /**
     * Fall back to the locale-appropriate translation when the caller sent
     * only a `translations` map and no top-level title/message.
     *
     * @param  array<string, array{title?: string, message?: string}>  $translations
     * @return array{0: string, 1: string}
     */
    private function resolveTitleAndMessage(string $title, string $message, array $translations): array
    {
        if ((! empty($title) && ! empty($message)) || empty($translations)) {
            return [$title, $message];
        }

        $locale = app()->getLocale() ?: config('app.locale', 'en');
        $fallbackLocale = config('app.fallback_locale', 'en');

        $resolved = $translations[$locale] ?? $translations[$fallbackLocale] ?? reset($translations);

        if (! is_array($resolved)) {
            return [$title, $message];
        }

        return [
            $title !== '' ? $title : ($resolved['title'] ?? ''),
            $message !== '' ? $message : ($resolved['message'] ?? ''),
        ];
    }

    /**
     * Translate the service's "no users"/"user not found" runtime errors into
     * 404s without echoing the raw exception message back to the client.
     */
    private function handleSendRuntimeError(\RuntimeException $e, int $userType)
    {
        if (str_contains($e->getMessage(), 'No users found')) {
            return $this->errorResponse(
                ['user_type' => NotificationUserType::label($userType)],
                __('notification::app.notifications.no-users-found'),
                404
            );
        }

        if (str_contains($e->getMessage(), 'User not found')) {
            preg_match('/User not found: (\d+)/', $e->getMessage(), $matches);

            return $this->errorResponse(
                [
                    'user_id' => $matches[1] ?? null,
                    'user_type' => NotificationUserType::label($userType),
                ],
                __('basemodule::app.not-found'),
                404
            );
        }

        return $this->serverError($e, 'sendNotification');
    }

    /**
     * Log the failure server-side and return a generic 500. Exception
     * messages, file paths and stack traces are never sent to the client.
     */
    private function restorePayload(Request $request, array $data): array|\stdClass
    {
        return JsonFormData::restore($data, JsonFormData::original($request)->data ?? null, self::DELIVERY_KEYS);
    }

    private function serverError(\Throwable $e, string $action)
    {
        Log::error("Admin notification {$action} failed: {$e->getMessage()}", [
            'action' => $action,
            'exception' => $e,
        ]);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }
}
