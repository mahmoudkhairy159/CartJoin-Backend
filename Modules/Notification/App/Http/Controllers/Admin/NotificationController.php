<?php

namespace Modules\Notification\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Http\Requests\Admin\SendNotificationRequest;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\resources\Admin\Notification\NotificationCollection;
use Modules\Notification\App\resources\Admin\Notification\NotificationResource;
use Modules\Notification\App\resources\Shared\Notification\NotificationCollection as SharedNotificationCollection;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

class NotificationController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    protected NotificationRepositoryInterface $notificationRepository;

    public function __construct(NotificationRepositoryInterface $notificationRepository)
    {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->notificationRepository = $notificationRepository;

        // Permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:notifications.show'])->only(['index', 'show', 'statistics']);
        // $this->middleware(['permission:notifications.update'])->only(['update', 'markAsRead', 'markAllAsRead', 'test']);
        // $this->middleware(['permission:notifications.destroy'])->only(['destroy']);
        $this->middleware(['permission:notifications.send'])->only(['sendNotification']);
        $this->middleware(['permission:notifications.resend'])->only(['reSendNotification']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $filters = $request->all();

            $with = ['user', 'topic', 'users'];
            // Load nested relations for users (broadcast notifications)
            $with[] = 'users.user';

            // Dynamically eager load extra relations based on user_type if filter is present
            if (isset($filters['user_type'])) {
                switch ($filters['user_type']) {
                    case User::class:
                        $with[] = 'user.tenant';
                        $with[] = 'users.user.tenant';
                        break;
                    case Admin::class:
                    case TenantAdmin::class:
                        // No extra relations for admin / tenant admin
                        break;
                }
            }
            // Note: We don't load all nested relations when user_type is not specified.
            $selected = [];
            $withCount = ['users'];
            $filters['channel'] = 'database';

            $perPage = $request->get('per_page', 15);

            $notifications = $this->notificationRepository->listNotifications(
                $filters,
                $with,
                $selected,
                $withCount,
                $perPage
            );

            return $this->successResponse(new NotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(int $id)
    {
        try {
            $with = ['user', 'topic', 'translations', 'users', 'users.user'];

            // Load nested relations conditionally based on user type
            // We'll load them safely - if the relation doesn't exist, it will be ignored
            // The resource will check if relations are loaded before accessing them

            $selected = [];
            $withCount = [];

            $notification = $this->notificationRepository->find($id, $with, $selected, $withCount);

            if (! $notification) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            return $this->successResponse(new NotificationResource($notification));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id)
    {
        try {
            $validated = $request->validate([
                'topic_id' => 'sometimes|nullable|exists:notification_topics,id',
                'type' => 'sometimes|string',
                'channel' => 'sometimes|string',
                'status' => 'sometimes|string|in:pending,sent,failed',
                'data' => 'sometimes|array',
                'translations' => 'sometimes|array',
                'translations.*.title' => 'required_with:translations|string|max:255',
                'translations.*.message' => 'required_with:translations|string',
            ]);

            // Handle translations separately
            $translations = $validated['translations'] ?? null;
            unset($validated['translations']);

            $updated = $this->notificationRepository->update($validated, $id);

            // Update translations if provided
            if ($updated && $translations) {
                $notification = Notification::find($id);
                foreach ($translations as $locale => $translation) {
                    $notification->translateOrNew($locale)->title = $translation['title'] ?? '';
                    $notification->translateOrNew($locale)->message = $translation['message'] ?? '';
                }
                $notification->save();
            }

            if ($updated) {
                $notification = $this->notificationRepository->find($id, ['user', 'topic', 'translations']);

                return $this->successResponse(
                    new NotificationResource($notification),
                    __('notification::app.notifications.updated-successfully')
                );
            }

            return $this->errorResponse(
                [],
                __('notification::app.notifications.updated-failed'),
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id)
    {
        try {
            $deleted = $this->notificationRepository->delete($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('notification::app.notifications.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->errorResponse(
                [],
                __('notification::app.notifications.deleted-failed'),
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Mark notification as read.
     */
    public function markAsRead(int $id)
    {
        try {
            $marked = $this->notificationRepository->markAsRead($id);

            if ($marked) {
                $notification = $this->notificationRepository->find($id, ['user']);

                return $this->successResponse(
                    new NotificationResource($notification),
                    __('notification::app.notifications.marked-as-read')
                );
            }

            return $this->errorResponse(
                [],
                __('notification::app.notifications.not-found'),
                404
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Mark all notifications as read for a user.
     */
    public function markAllAsRead(Request $request)
    {
        try {
            $validated = $request->validate([
                'user_id' => 'required|integer',
                'user_type' => 'nullable|string',
            ]);

            $count = $this->notificationRepository->markAllAsRead(
                $validated['user_id'],
                $validated['user_type'] ?? null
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

    /**
     * Get notification statistics.
     *
     * REQ-024-003: one aggregate query instead of six independent COUNT()
     * calls. Response shape, keys, values, and status code are unchanged.
     * Uses SUM(CASE WHEN ...) for cross-database portability (SQLite tests +
     * MySQL production).
     */
    public function statistics()
    {
        try {
            $row = Notification::query()
                ->selectRaw(
                    'COUNT(*) AS total, '.
                    'SUM(CASE WHEN status = \'sent\' THEN 1 ELSE 0 END) AS sent, '.
                    'SUM(CASE WHEN status = \'pending\' THEN 1 ELSE 0 END) AS pending, '.
                    'SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) AS failed, '.
                    'SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END) AS `read`, '.
                    'SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) AS unread'
                )
                ->first();

            $stats = [
                'total' => (int) ($row->total ?? 0),
                'sent' => (int) ($row->sent ?? 0),
                'pending' => (int) ($row->pending ?? 0),
                'failed' => (int) ($row->failed ?? 0),
                'read' => (int) ($row->read ?? 0),
                'unread' => (int) ($row->unread ?? 0),
            ];

            return $this->successResponse($stats);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Send a test notification
     */
    public function test(Request $request)
    {
        try {
            $validated = $request->validate([
                'user_id' => 'nullable|integer',
                'user_type' => 'nullable|string',
                'title' => 'nullable|string|max:255',
                'message' => 'nullable|string',
                'channels' => 'nullable|array|min:1',
                'channels.*' => 'in:database,email,sms,fcm',
                'type' => 'sometimes|string',
                'data' => 'sometimes|array',
            ]);

            // Map user types to their corresponding class names
            $userTypeMap = [
                'user' => User::class,
                'tenant_admin' => TenantAdmin::class,
                'admin' => Admin::class,
            ];

            $userTypeKey = $validated['user_type'] ?? 'user';

            $userClass = $userTypeMap[$userTypeKey] ?? $userTypeKey;

            if (! class_exists($userClass)) {
                return $this->errorResponse(
                    ['user_type' => $userClass],
                    __('notification::app.notifications.invalid-user-type'),
                    400
                );
            }

            $user = $userClass::find($validated['user_id']);

            if (! $user) {
                return $this->errorResponse(
                    [
                        'user_id' => $validated['user_id'],
                        'user_type' => $userClass,
                    ],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $notificationService = app(NotificationServiceInterface::class);

            try {
                $notificationService->sendSystemNotification(
                    type: NotificationType::SYSTEM_ANNOUNCEMENT,
                    user: $user,
                    replacements: [
                        'time' => now()->toDateTimeString(),
                    ],
                    channels: ['database', 'fcm']
                );
                // $notificationService->sendToUsers(
                //     [8, 11],
                //     $validated['title'],
                //     $validated['message'],
                //     $validated['channels'],
                //     array_merge($validated['data'] ?? [], [
                //         'type' => $validated['type'] ?? 'test',
                //     ])
                // );
                // $notificationService->sendCustomNotification(
                //     $user,
                //     $validated['title'],
                //     $validated['message'],
                //     $validated['channels'],
                //     array_merge($validated['data'] ?? [], [
                //         'type' => $validated['type'] ?? 'test',
                //     ])
                // );
            } catch (Exception $serviceException) {
                Log::error('Notification service error in test endpoint', [
                    'error' => $serviceException->getMessage(),
                    'trace' => $serviceException->getTraceAsString(),
                    'user_id' => $user->id,
                    'channels' => $validated['channels'],
                ]);

                return $this->errorResponse(
                    [
                        'error' => $serviceException->getMessage(),
                        'file' => $serviceException->getFile(),
                        'line' => $serviceException->getLine(),
                    ],
                    'Failed to send notification: '.$serviceException->getMessage(),
                    500
                );
            }

            return $this->successResponse(
                [
                    'user_id' => $user->id,
                    'user_type' => get_class($user),
                    'channels' => $validated['channels'],
                    'title' => $validated['title'],
                    'message' => $validated['message'],
                ],
                __('notification::app.notifications.test-sent-successfully')
            );
        } catch (ValidationException $e) {
            return $this->errorResponse(
                [
                    'errors' => $e->errors(),
                ],
                'Validation failed',
                422
            );
        } catch (Exception $e) {
            Log::error('Notification test endpoint error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return $this->errorResponse(
                [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function sendNotification(SendNotificationRequest $request)
    {
        try {
            $validated = $request->validated();

            // Map type to NotificationType enum if provided
            $notificationType = null;
            if (isset($validated['type'])) {
                try {
                    $notificationType = NotificationType::from($validated['type']) ?? NotificationType::CUSTOM;
                } catch (\ValueError $e) {
                    return $this->errorResponse(
                        ['type' => $validated['type']],
                        __('notification::app.notifications.invalid-notification-type'),
                        400
                    );
                }
            }

            // Extract title and message (from direct fields or from translations)
            $title = $validated['title'] ?? '';
            $message = $validated['message'] ?? '';
            $translations = $validated['translations'] ?? $validated['data']['translations'] ?? [];

            if (empty($title) || empty($message)) {
                $locale = app()->getLocale() ?? config('app.locale', 'en');
                $fallbackLocale = config('app.fallback_locale', 'en');
                if (! empty($translations)) {
                    $resolved = $translations[$locale] ?? $translations[$fallbackLocale] ?? reset($translations);
                    if (is_array($resolved)) {
                        if (empty($title)) {
                            $title = $resolved['title'] ?? '';
                        }
                        if (empty($message)) {
                            $message = $resolved['message'] ?? '';
                        }
                    }
                }
            }

            // Add translations to data if provided (so channels receive them)
            $data = $validated['data'] ?? [];
            if (! empty($translations)) {
                $data['translations'] = $translations;
            }

            $notificationService = app(NotificationServiceInterface::class);

            try {
                $result = $notificationService->sendNotificationByUserType(
                    $validated['user_type'],
                    $validated['user_ids'] ?? null,
                    $title,
                    $message,
                    $validated['channels'] ?? ['database', 'fcm'],
                    $notificationType,
                    $data
                );

                return $this->successResponse(
                    $result,
                    __('notification::app.notifications.sent-successfully', ['count' => $result['recipients_count']])
                );
            } catch (\InvalidArgumentException $e) {
                return $this->errorResponse(
                    ['user_type' => NotificationUserType::label($validated['user_type'])],
                    __('notification::app.notifications.invalid-user-type'),
                    400
                );
            } catch (\RuntimeException $e) {
                // Check if it's a "no users found" error
                if (str_contains($e->getMessage(), 'No users found')) {
                    return $this->errorResponse(
                        ['user_type' => NotificationUserType::label($validated['user_type'])],
                        __('notification::app.notifications.no-users-found'),
                        404
                    );
                }

                // Check if it's a "user not found" error
                if (str_contains($e->getMessage(), 'User not found')) {
                    // Extract user ID from error message
                    preg_match('/User not found: (\d+)/', $e->getMessage(), $matches);
                    $userId = $matches[1] ?? null;

                    return $this->errorResponse(
                        [
                            'user_id' => $userId,
                            'user_type' => NotificationUserType::label($validated['user_type']) ?? null,
                        ],
                        __('basemodule::app.not-found'),
                        404
                    );
                }

                // Generic runtime error
                throw $e;
            }
        } catch (ValidationException $e) {
            return $this->errorResponse(
                [
                    'errors' => $e->errors(),
                ],
                'Validation failed',
                422
            );
        } catch (Exception $e) {
            Log::error('Notification send endpoint error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return $this->errorResponse(
                [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function reSendNotification(Request $request, int $id)
    {
        try {
            // $validated = $request->validate([
            //     'notification_id' => 'required|integer',
            // ]);

            $notification = Notification::find($id);

            if (! $notification) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $notificationService = app(NotificationServiceInterface::class);

            // Get optional locale from request
            $locale = $request->input('locale');

            $result = $notificationService->reSendNotification($notification, $locale);

            return $this->successResponse(
                $result,
                __('notification::app.notifications.resent-successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                $e->getMessage() ?: __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function myIndex()
    {
        try {
            $notifications = $this->notificationRepository->getUserNotifications(Auth::id(), Admin::class, ['channel' => 'database']);

            return $this->successResponse(new SharedNotificationCollection($notifications));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function myMarkAsRead(int $id)
    {
        try {
            $marked = $this->notificationRepository->markAsReadForUser($id, Auth::guard('admin-api')->id(), Admin::class);

            if ($marked) {
                return $this->successResponse(
                    [],
                    __('notification::app.notifications.marked-as-read')
                );
            }

            return $this->errorResponse(
                [],
                __('notification::app.notifications.not-found'),
                404
            );

        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function myMarkAllAsRead()
    {
        try {
            $count = $this->notificationRepository->markAllAsRead(Auth::id(), Admin::class);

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
}
