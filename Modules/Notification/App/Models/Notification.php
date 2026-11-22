<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use App\Contracts\Tenancy\TenantContextInterface;
use Astrotomic\Translatable\Translatable;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\App\Models\CoreConfig;
use Modules\Notification\App\Filters\NotificationFilter;

class Notification extends Model
{
    use Filterable, HasFactory, Prunable, Translatable;

    public const PRIVATE_BILLING_TYPE = 'subscription_update';

    public const PRIVATE_ORDER_DRAFT_TYPE = 'order_draft_reminder';

    public const PRIVATE_REVIEW_INVITATION_TYPE = 'review_invitation';

    private const AUTO_DELETE_ENABLED_KEY = 'auto_delete_notifications';

    private const AUTO_DELETE_DAYS_KEY = 'auto_delete_notifications_days';

    private const DEFAULT_AUTO_DELETE_ENABLED = false;

    private const DEFAULT_AUTO_DELETE_DAYS = 90;

    private const MAX_AUTO_DELETE_DAYS = 3650;

    /**
     * Cache CoreConfig values for the current process.
     *
     * @var array<string, string|null>
     */
    private static array $coreConfigCache = [];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'system_notifications';

    /**
     * Translatable attributes.
     *
     * @var array
     */
    public $translatedAttributes = [
        'title',
        'message',
    ];

    /**
     * The foreign key for the translation relationship.
     *
     * @var string
     */
    public $translationForeignKey = 'system_notification_id';

    /**
     * The translation model class name.
     *
     * @var string
     */
    public $translationModel = NotificationTranslation::class;

    // The user can be a customer, admin, or tenant admin.
    protected $fillable = [
        'tenant_id',
        'topic_id',
        'user_id',
        'user_type',
        'read_at',
        'type',
        'data',
        'status',
        'channel',
        'sent_at',
        'is_broadcast',
        'recipients_count',
        'target',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
        'sent_at' => 'datetime',
        'is_broadcast' => 'boolean',

    ];

    /**
     * Get the topic this notification was sent to
     */
    protected static function booted(): void
    {
        static::creating(function (self $notification): void {
            if ($notification->tenant_id === null && app(TenantContextInterface::class)->id() !== null) {
                $notification->tenant_id = app(TenantContextInterface::class)->id();
            }
        });
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(NotificationTopic::class, 'topic_id');
    }

    /**
     * Get the user (polymorphic) - for single-user notifications
     */
    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }

    /**
     * Get all users who received this notification (for broadcasts)
     */
    public function users(): HasMany
    {
        return $this->hasMany(NotificationUser::class, 'system_notification_id');
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(): bool
    {
        return $this->update(['read_at' => now()]);
    }

    /**
     * Check if notification is read
     */
    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /**
     * Scope for unread notifications
     */
    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }

    /**
     * Scope for read notifications
     */
    public function scopeRead($query)
    {
        return $query->whereNotNull('read_at');
    }

    /**
     * Scope for sent notifications
     */
    public function scopeSent($query)
    {
        return $query->where('status', 'sent');
    }

    /**
     * Scope for pending notifications
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for failed notifications
     */
    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    /**
     * Get the filter class for this model
     *
     * @return string
     */
    public function modelFilter()
    {
        return $this->provideFilter(NotificationFilter::class);
    }

    /**
     * Get the pruning rules for this model.
     */
    public function prunable(): Builder
    {
        if (! self::autoDeleteEnabled()) {
            // Disabled: return an empty query.
            return static::query()->whereKey([]);
        }

        return static::query()
            ->where('created_at', '<', now()->subDays(self::autoDeleteDays()));
    }

    private static function autoDeleteEnabled(): bool
    {
        return self::coreConfig(
            key: self::AUTO_DELETE_ENABLED_KEY,
            fallback: self::DEFAULT_AUTO_DELETE_ENABLED ? '1' : '0'
        ) === '1';
    }

    private static function autoDeleteDays(): int
    {
        $days = (int) self::coreConfig(
            key: self::AUTO_DELETE_DAYS_KEY,
            fallback: (string) self::DEFAULT_AUTO_DELETE_DAYS
        );

        if ($days < 1) {
            $days = self::DEFAULT_AUTO_DELETE_DAYS;
        }

        return min(self::MAX_AUTO_DELETE_DAYS, $days);
    }

    private static function coreConfig(string $key, string $fallback): string
    {
        $fromDb = self::coreConfigValue($key);
        if (is_string($fromDb) && $fromDb !== '') {
            return $fromDb;
        }

        $fromConfig = config("core_config.{$key}.value");
        if (is_string($fromConfig) && $fromConfig !== '') {
            return $fromConfig;
        }

        return $fallback;
    }

    private static function coreConfigValue(string $key): ?string
    {
        if (array_key_exists($key, self::$coreConfigCache)) {
            return self::$coreConfigCache[$key];
        }

        $value = CoreConfig::query()
            ->where('key', $key)
            ->value('value');

        self::$coreConfigCache[$key] = is_string($value) ? $value : null;

        return self::$coreConfigCache[$key];
    }
}
