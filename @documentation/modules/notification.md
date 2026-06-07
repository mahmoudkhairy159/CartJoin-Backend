# Notification Module

Generated from static source analysis on 2026-06-07. Laravel boots (`php artisan --version` returns 12.58.0), but runtime route-list generation is blocked by missing local database table `core_configs`; API docs remain source-derived.


## Domain Migration Classification

| Field | Value |
| --- | --- |
| Classification | Reusable Communication Infrastructure |
| Target e-commerce action | Keep topics, subscriptions, FCM tokens, and notifications. Retarget driver/user language to customer/vendor/order events. |

## Overview

Notifications, translations, users, topics, subscriptions, FCM tokens, and audience targeting.

## Structure

| Type | Count | Paths |
| --- | --- | --- |
| Models | 6 | Modules/Notification/App/Models/AdminFcmToken.php<br>Modules/Notification/App/Models/Notification.php<br>Modules/Notification/App/Models/NotificationSubscription.php<br>Modules/Notification/App/Models/NotificationTopic.php<br>Modules/Notification/App/Models/NotificationTranslation.php<br>Modules/Notification/App/Models/NotificationUser.php |
| Controllers | 5 | Modules/Notification/App/Http/Controllers/Admin/NotificationController.php<br>Modules/Notification/App/Http/Controllers/Api/NotificationController.php<br>Modules/Notification/App/Http/Controllers/BaseUserNotificationController.php<br>Modules/Notification/App/Http/Controllers/Driver/NotificationController.php<br>Modules/Notification/App/Http/Controllers/Tenant/NotificationController.php |
| Requests | 4 | Modules/Notification/App/Http/Requests/Admin/SendNotificationRequest.php<br>Modules/Notification/App/Http/Requests/User/NotificationIndexRequest.php<br>Modules/Notification/App/Http/Requests/User/TopicSubscriptionRequest.php<br>Modules/Notification/App/Http/Requests/User/TopicUnsubscriptionRequest.php |
| Services | 5 | Modules/Notification/App/Services/Drivers/DatabaseDriver.php<br>Modules/Notification/App/Services/Drivers/EmailDriver.php<br>Modules/Notification/App/Services/Drivers/FcmDriver.php<br>Modules/Notification/App/Services/Drivers/SmsDriver.php<br>Modules/Notification/App/Services/NotificationService.php |
| Repositories | 1 | Modules/Notification/App/Repositories/NotificationRepository.php |
| Jobs | 1 | Modules/Notification/App/Jobs/SendNotificationJob.php |
| Events | 0 | None |
| Listeners | 0 | None |
| Policies | 0 | None |
| Middleware | 0 | None |

## Models

| Model | Fillable fields | Relationships | Path |
| --- | --- | --- | --- |
| AdminFcmToken | admin_id, token, device_id, device_type, device_name, app_version, is_active, last_used_at, expires_at | admin: belongsTo(\Modules\Admin\App\Models\Admin::class, 'admin_id') | Modules/Notification/App/Models/AdminFcmToken.php |
| Notification | topic_id, user_id, user_type, read_at, type, data, status, channel, sent_at, is_broadcast, recipients_count, target | topic: belongsTo(NotificationTopic::class, 'topic_id')<br>user: morphTo('user', 'user_type', 'user_id')<br>users: hasMany(NotificationUser::class, 'system_notification_id') | Modules/Notification/App/Models/Notification.php |
| NotificationSubscription | topic_id, subscriber_id, subscriber_type, channels, is_active, subscribed_at, unsubscribed_at | topic: belongsTo(NotificationTopic::class, 'topic_id')<br>subscriber: morphTo('subscriber', 'subscriber_type', 'subscriber_id') | Modules/Notification/App/Models/NotificationSubscription.php |
| NotificationTopic | key, name, description, type, identifier, is_system, is_active, metadata | subscriptions: hasMany(NotificationSubscription::class, 'topic_id') | Modules/Notification/App/Models/NotificationTopic.php |
| NotificationTranslation | system_notification_id, locale, title, message | notification: belongsTo(Notification::class, 'system_notification_id') | Modules/Notification/App/Models/NotificationTranslation.php |
| NotificationUser | system_notification_id, user_id, user_type, channel, status, read_at, sent_at | notification: belongsTo(Notification::class, 'system_notification_id')<br>user: morphTo('user', 'user_type', 'user_id') | Modules/Notification/App/Models/NotificationUser.php |

## Controllers

| Controller | Public actions | Path |
| --- | --- | --- |
| NotificationController | index, show, update, destroy, markAsRead, markAllAsRead, statistics, test, sendNotification, reSendNotification, myIndex, myMarkAsRead, myMarkAllAsRead | Modules/Notification/App/Http/Controllers/Admin/NotificationController.php |
| NotificationController | No public actions found | Modules/Notification/App/Http/Controllers/Api/NotificationController.php |
| BaseUserNotificationController | index, show, markAsRead, markAllAsRead, subscribe, unsubscribe, subscriptions, topics | Modules/Notification/App/Http/Controllers/BaseUserNotificationController.php |
| NotificationController | No public actions found | Modules/Notification/App/Http/Controllers/Driver/NotificationController.php |
| NotificationController | No public actions found | Modules/Notification/App/Http/Controllers/Tenant/NotificationController.php |

## Database

| Table | Columns / changes | Migration |
| --- | --- | --- |
| driver_fcm_tokens | id()<br>unsignedBigInteger('driver_id')->nullable() nullable<br>string('token')->nullable() nullable<br>string('device_id')->nullable() nullable<br>timestamps()<br>text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version') | Modules/Driver/Database/migrations/2024_09_13_105039_create_driver_fcm_tokens_table.php |
| notification_topics | id()<br>string('key')->unique()->index()<br>string('name')<br>text('description')->nullable() nullable<br>string('type')->index()<br>string('identifier')->nullable()->index() nullable<br>boolean('is_system')->default(false)->index()<br>boolean('is_active')->default(true)->index()<br>json('metadata')->nullable() nullable<br>timestamps() | Modules/Notification/database/migrations/2024_01_02_000000_create_notification_topics_table.php |
| system_notifications | id()<br>foreignId('topic_id')->nullable()->constrained('notification_topics')->nullOnDelete()->index() nullable constrained<br>nullableMorphs('user')<br>string('type')->default('custom')->index()<br>string('target')->nullable()->index() nullable<br>string('channel')->default('database')->index()<br>json('data')->nullable() nullable<br>string('status')->default('pending')->index()<br>boolean('is_broadcast')->default(false)->index()<br>integer('recipients_count')->default(0)->index() | Modules/Notification/database/migrations/2024_01_02_000000_create_notifications_table.php |
| notification_subscriptions | id()<br>foreignId('topic_id')->constrained('notification_topics')->cascadeOnDelete() constrained cascadeOnDelete<br>nullableMorphs('subscriber')<br>json('channels')->nullable() nullable<br>boolean('is_active')->default(true)->index()<br>timestamp('subscribed_at')->useCurrent()<br>timestamp('unsubscribed_at')->nullable() nullable<br>timestamps() | Modules/Notification/database/migrations/2024_01_03_000000_create_notification_subscriptions_table.php |
| system_notification_translations | id()<br>foreignId('system_notification_id')<br>string('locale', 10)->index()<br>string('title')<br>text('message') | Modules/Notification/database/migrations/2024_01_04_000000_create_system_notification_translations_table.php |
| system_notification_users | id()<br>foreignId('system_notification_id')<br>unsignedBigInteger('user_id')->index()<br>string('user_type')->index()<br>string('channel')->default('database')->index()<br>string('status')->default('pending')->index()<br>timestamp('read_at')->nullable()->index() nullable<br>timestamp('sent_at')->nullable() nullable<br>timestamps() | Modules/Notification/database/migrations/2024_01_05_000000_create_system_notification_users_table.php |
| fcm_tokens | text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version')<br>timestamp('last_used_at')->nullable()->after('is_active') nullable<br>timestamp('expires_at')->nullable()->after('last_used_at') nullable<br>dropColumn('expires_at')<br>dropColumn('last_used_at')<br>dropColumn('is_active') | Modules/Notification/database/migrations/2024_01_06_000000_update_fcm_tokens_table.php |
| tenant_admin_fcm_tokens | text('token')->change()<br>string('device_type')->nullable()->index()->after('device_id') nullable<br>string('device_name')->nullable()->after('device_type') nullable<br>string('app_version')->nullable()->after('device_name') nullable<br>boolean('is_active')->default(true)->index()->after('app_version')<br>timestamp('last_used_at')->nullable()->after('is_active') nullable<br>timestamp('expires_at')->nullable()->after('last_used_at') nullable<br>dropColumn('expires_at')<br>dropColumn('last_used_at')<br>dropColumn('is_active') | Modules/Notification/database/migrations/2024_01_08_000000_update_tenant_admin_fcm_tokens_table.php |
| admin_fcm_tokens | id()<br>unsignedBigInteger('admin_id')->nullable() nullable<br>text('token')<br>string('device_id')->nullable()->index() nullable<br>string('device_type')->nullable()->index() nullable<br>string('device_name')->nullable() nullable<br>string('app_version')->nullable() nullable<br>boolean('is_active')->default(true)->index()<br>timestamp('last_used_at')->nullable() nullable<br>timestamp('expires_at')->nullable() nullable | Modules/Notification/database/migrations/2024_01_09_000000_create_admin_fcm_tokens_table.php |

## APIs

| Route file | Route declarations | Evidence |
| --- | --- | --- |
| Modules/Notification/routes/admin-api.php | 16 | L6: Route::middleware(['auth:admin-api'])->prefix('v1')->name('admin-api.')->group(function () {<br>L7: Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {<br>L8: Route::get('/', 'index')->name('index');<br>L9: Route::get('/{id}', 'show')->name('show');<br>L10: Route::put('/{id}', 'update')->name('update');<br>L11: Route::delete('/{id}', 'destroy')->name('destroy');<br>L12: Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');<br>L13: Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');<br>L14: Route::get('/statistics/overview', 'statistics')->name('statistics');<br>L15: Route::post('/test', 'test')->name('test'); |
| Modules/Notification/routes/api.php | 11 | L6: Route::prefix('v1')->name('user-api.')->group(function () {<br>L7: Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {<br>L8: Route::middleware('auth:user-api')->group(function () {<br>L9: Route::get('/', 'index')->name('index');<br>L10: Route::get('/{id}', 'show')->name('show');<br>L11: Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');<br>L12: Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');<br>L14: Route::get('/topics', 'topics')->name('topics');<br>L15: Route::get('/subscriptions', 'subscriptions')->name('subscriptions');<br>L16: Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe'); |
| Modules/Notification/routes/driver-api.php | 10 | L6: Route::prefix('v1')->name('driver-api.')->group(function () {<br>L7: Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {<br>L8: Route::get('/', 'index')->name('index');<br>L9: Route::get('/{id}', 'show')->name('show');<br>L10: Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');<br>L11: Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');<br>L13: Route::get('/topics', 'topics')->name('topics');<br>L14: Route::get('/subscriptions', 'subscriptions')->name('subscriptions');<br>L15: Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');<br>L16: Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe'); |
| Modules/Notification/routes/tenant-api.php | 10 | L6: Route::prefix('v1')->name('tenant-api.')->group(function () {<br>L7: Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {<br>L8: Route::get('/', 'index')->name('index');<br>L9: Route::get('/{id}', 'show')->name('show');<br>L10: Route::post('/{id}/mark-as-read', 'markAsRead')->name('mark-as-read');<br>L11: Route::post('/mark-all-as-read', 'markAllAsRead')->name('mark-all-as-read');<br>L13: Route::get('/topics', 'topics')->name('topics');<br>L14: Route::get('/subscriptions', 'subscriptions')->name('subscriptions');<br>L15: Route::post('/topics/subscribe', 'subscribe')->name('topics.subscribe');<br>L16: Route::post('/topics/unsubscribe', 'unsubscribe')->name('topics.unsubscribe'); |
| Modules/Notification/routes/web.php | 2 | L6: Route::middleware(['auth', 'verified'])->group(function () {<br>L7: Route::resource('notifications', NotificationController::class)->names('notification'); |

## Permissions

- `notifications.destroy`
- `notifications.resend`
- `notifications.send`
- `notifications.show`
- `notifications.update`

## Dependencies

Outgoing: Admin, Core, User, Driver, Tenant

Incoming: Admin, HR

## Extension Points

Add future code within this module folder; use providers for bindings, routes for endpoints, requests for validation, resources for responses, and migrations for schema.