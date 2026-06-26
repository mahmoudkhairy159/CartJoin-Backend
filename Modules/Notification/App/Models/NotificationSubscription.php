<?php

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'topic_id',
        'subscriber_id',
        'subscriber_type',
        'channels',
        'is_active',
        'subscribed_at',
        'unsubscribed_at',
    ];

    protected $casts = [
        'channels' => 'array',
        'is_active' => 'boolean',
        'subscribed_at' => 'datetime',
        'unsubscribed_at' => 'datetime',

    ];

    /**
     * Get the topic for this subscription
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(NotificationTopic::class, 'topic_id');
    }

    /**
     * Get the subscriber (polymorphic)
     */
    public function subscriber(): MorphTo
    {
        return $this->morphTo('subscriber', 'subscriber_type', 'subscriber_id');
    }

    /**
     * Subscribe a user to a topic
     */
    public static function subscribe($subscriber, int $topicId, ?array $channels = null): self
    {
        return static::updateOrCreate(
            [
                'topic_id' => $topicId,
                'subscriber_id' => $subscriber->id,
                'subscriber_type' => get_class($subscriber),
            ],
            [
                'channels' => $channels,
                'is_active' => true,
                'subscribed_at' => now(),
                'unsubscribed_at' => null,
            ]
        );
    }

    /**
     * Unsubscribe a user from a topic
     */
    public static function unsubscribe($subscriber, int $topicId): bool
    {
        return static::where('topic_id', $topicId)
            ->where('subscriber_id', $subscriber->id)
            ->where('subscriber_type', get_class($subscriber))
            ->update([
                'is_active' => false,
                'unsubscribed_at' => now(),
            ]);
    }

    /**
     * Check if subscriber is subscribed to topic
     */
    public static function isSubscribed($subscriber, int $topicId): bool
    {
        return static::where('topic_id', $topicId)
            ->where('subscriber_id', $subscriber->id)
            ->where('subscriber_type', get_class($subscriber))
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Scope for active subscriptions
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
