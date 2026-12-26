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
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Http\Requests\Admin\ListNotificationsRequest;
use Modules\Notification\App\Http\Requests\Admin\MarkAllAsReadRequest;
use Modules\Notification\App\Http\Requests\Admin\NotificationDetailRequest;
use Modules\Notification\App\Http\Requests\Admin\SendNotificationRequest;
use Modules\Notification\App\Http\Requests\Admin\UpdateNotificationRequest;
use Modules\Notification\App\Http\Requests\User\NotificationIndexRequest;
use Modules\Notification\App\Http\Resources\NotificationCampaignResource;
use Modules\Notification\App\resources\Admin\Notification\NotificationCollection;
use Modules\Notification\App\resources\Admin\Notification\NotificationResource;
use Modules\Notification\App\resources\Shared\Notification\NotificationCollection as SharedNotificationCollection;
use Modules\User\App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class NotificationController extends Controller
{
    use ApiResponseTrait;

    /** Delivery directives retain the existing request normalization. */
    private const DELIVERY_KEYS = [
        '_notification_tenant_id', '_original_fcm_tokens', 'delivery_mode', 'is_broadcast', 'message',
        'notification_id', 'preferred_locale',
        'replacements', 'reply_to', 'resend_from_notification_id', 'title', 'to', 'topic_id',
        'translations', 'type', 'user_id', 'user_type',
    ];

    protected string $guard;

    public function __construct(
        protected NotificationServiceInterface $notificationService,
        private readonly NotificationCampaignServiceInterface $campaigns,
    ) {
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
    public function index(ListNotificationsRequest $request)
    {
        try {
            $filters = $request->filters();

            $with = ['translations', 'user', 'topic', 'users', 'users.user'];

            // Customers are tenant-bound, so their listing rows carry the tenant.
            // Admin/TenantAdmin recipients have no extra relation to load.
            if (($filters['userType'] ?? null) === User::class) {
                $with[] = 'user.tenant';
                $with[] = 'users.user.tenant';
            }

            $notifications = $this->notificationService->listNotifications(
                $filters,
                $with,
                [],
                ['users'],
                (int) $request->validated('per_page', 15)
            );

            return $this->successResponse(new NotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->serverError($e, 'index');
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(NotificationDetailRequest $request, int $id)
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
            if ($request->validated('include_data')
                && $admin instanceof Admin
                && $admin->hasPermission('notifications.update')) {
                $resource->withEditableData();
            }

            $resource->withDeliverySummary($this->notificationService->getDeliverySummary($id));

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
            $key = $request->header('Idempotency-Key');
            abort_unless(is_string($key) && preg_match('/^[a-zA-Z0-9_.:-]{8,120}$/D', $key), 422, __('notification::campaign.invalid_key'));
            $campaign = $this->campaigns->create($request->user($this->guard), $request->validated(), $key, immediate: true);

            return $this->successResponse(new NotificationCampaignResource($campaign), __('notification::campaign.queued'), 202);
        } catch (HttpExceptionInterface $error) {
            return $this->errorResponse([], $error->getMessage() ?: __('notification::app.notifications.not-found'), $error->getStatusCode());
        } catch (Exception $error) {
            return $this->serverError($error, 'sendNotification');
        }
    }

    /**
     * Resend a failed or pending notification.
     */
    public function reSendNotification(NotificationDetailRequest $request, int $id)
    {
        try {
            $result = $this->notificationService->resendNotificationById(
                $id,
                $request->validated('locale')
            );

            if ($result === null) {
                return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
            }

            return $this->successResponse(
                $result,
                __('notification::campaign.retry_queued')
            );
        } catch (\DomainException) {
            return $this->errorResponse([], __('notification::campaign.no_retry'), 422);
        } catch (Exception $error) {
            return $this->serverError($error, 'reSendNotification');
        }
    }

    /**
     * The authenticated admin's own notification inbox.
     */
    public function myIndex(NotificationIndexRequest $request)
    {
        $userId = Auth::guard($this->guard)->id();
        $filters = $request->safe()->only(['read', 'channel', 'status', 'search', 'category']);
        $notifications = $this->notificationService->getInbox(
            $userId,
            Admin::class,
            $filters,
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(new SharedNotificationCollection(
            $notifications,
            $this->notificationService->getInboxUnreadCount($userId, Admin::class),
        ));
    }

    public function myUnreadCount()
    {
        return $this->successResponse([
            'unread_count' => $this->notificationService->getInboxUnreadCount(Auth::guard($this->guard)->id(), Admin::class),
        ]);
    }

    public function myMarkAsRead(int $id)
    {
        $userId = Auth::guard($this->guard)->id();
        if (! $this->notificationService->markInboxNotificationAsRead($id, $userId, Admin::class)) {
            return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
        }

        return $this->successResponse([
            'unread_count' => $this->notificationService->getInboxUnreadCount($userId, Admin::class),
        ], __('notification::app.notifications.marked-as-read'));
    }

    public function myMarkAllAsRead()
    {
        $userId = Auth::guard($this->guard)->id();
        $count = $this->notificationService->markInboxAsRead($userId, Admin::class);

        return $this->successResponse([
            'count' => $count,
            'unread_count' => $this->notificationService->getInboxUnreadCount($userId, Admin::class),
        ], __('notification::app.notifications.all-marked-as-read', ['count' => $count]));
    }

    public function myDismiss(int $id)
    {
        $userId = Auth::guard($this->guard)->id();
        if (! $this->notificationService->dismissInboxNotification($id, $userId, Admin::class)) {
            return $this->errorResponse([], __('notification::app.notifications.not-found'), 404);
        }

        return $this->successResponse([
            'unread_count' => $this->notificationService->getInboxUnreadCount($userId, Admin::class),
        ]);
    }

    private function restorePayload(Request $request, array $data): array|\stdClass
    {
        $clean = array_diff_key($data, array_flip(self::DELIVERY_KEYS));

        return JsonFormData::restore($clean, JsonFormData::original($request)->data ?? null, self::DELIVERY_KEYS);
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
