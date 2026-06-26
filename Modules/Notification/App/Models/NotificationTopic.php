<?php

namespace Modules\Notification\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationTopic extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'name',
        'description',
        'type',
        'identifier',
        'is_system',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'metadata' => 'array',

    ];

    /**
     * Get subscriptions for this topic
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(NotificationSubscription::class, 'topic_id');
    }

    /**
     * Get active subscriptions for this topic
     */
    public function activeSubscriptions(): HasMany
    {
        return $this->subscriptions()->where('is_active', true);
    }

    /**
     * Scope for system topics
     */
    public function scopeSystem($query)
    {
        return $query->where('is_system', true);
    }

    /**
     * Scope for custom topics
     */
    public function scopeCustom($query)
    {
        return $query->where('is_system', false);
    }

    /**
     * Scope for active topics
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Find or create a topic by key
     */
    public static function findOrCreateByKey(string $key, array $attributes = []): self
    {
        return static::firstOrCreate(
            ['key' => $key],
            array_merge([
                'name' => $key,
                'type' => 'custom',
                'is_system' => false,
                'is_active' => true,
            ], $attributes)
        );
    }
}
