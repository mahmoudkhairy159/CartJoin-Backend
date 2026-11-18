<?php

declare(strict_types=1);

namespace Modules\Notification\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;

class NotificationFilter extends ModelFilter
{
    /**
     * Search filter for notifications.
     * Searches in title, message, and type.
     *
     * @param  string  $search
     * @return Builder
     */
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('title', "%$search%")
                ->orWhereTranslationLike('message', "%$search%")
                ->orWhereLike('type', "%$search%");
        });
    }

    /**
     * Filter by user ID
     *
     * @param  int  $userId
     * @return Builder
     */
    public function userId($userId)
    {
        return $this->where('user_id', $userId);
    }

    /**
     * Filter by user type
     *
     * @param  string|int  $userType
     * @return Builder
     */
    public function userType($userType)
    {
        return $this->where('user_type', $userType);
    }

    /**
     * Filter by notification type
     *
     * @param  string  $type
     * @return Builder
     */
    public function type($type)
    {
        if (is_array($type)) {
            return $this->whereIn('type', $type);
        }

        return $this->where('type', $type);
    }

    /**
     * Filter by channel
     *
     * @param  string  $channel
     * @return Builder
     */
    public function channel($channel)
    {
        if (is_array($channel)) {
            return $this->whereIn('channel', $channel);
        }

        return $this->where('channel', $channel);
    }

    /**
     * Filter by status
     *
     * @param  string  $status
     * @return Builder
     */
    public function status($status)
    {
        if (is_array($status)) {
            return $this->whereIn('status', $status);
        }

        return $this->where('status', $status);
    }

    /**
     * Filter by read status
     *
     * @param  bool|string  $readAt
     * @return Builder
     */
    public function readAt($readAt)
    {
        if ($readAt === 'null' || $readAt === null || $readAt === false) {
            return $this->whereNull('read_at');
        }

        if ($readAt === 'not_null' || $readAt === true) {
            return $this->whereNotNull('read_at');
        }

        return $this->where('read_at', $readAt);
    }

    /**
     * Filter by topic ID
     *
     * @param  int  $topicId
     * @return Builder
     */
    public function topicId($topicId)
    {
        if (is_array($topicId)) {
            return $this->whereIn('topic_id', $topicId);
        }

        return $this->where('topic_id', $topicId);
    }

    /**
     * Filter notifications by a range of created_at dates.
     *
     * Accepts either an array of two dates or associative array with 'from' and/or 'to'
     * Example of $range:
     *   [2021-01-01, 2021-01-31]
     *   ['from' => '2021-01-01', 'to' => '2021-01-31']
     *
     * @param  array  $range
     * @return Builder
     */
    public function createdAtRange($range)
    {
        if (is_array($range)) {
            // If numeric array with two values
            if (array_keys($range) === [0, 1]) {
                [$from, $to] = $range;
                if ($from && $to) {
                    return $this->whereBetween('created_at', [$from, $to]);
                }
                if ($from) {
                    return $this->where('created_at', '>=', $from);
                }
                if ($to) {
                    return $this->where('created_at', '<=', $to);
                }
            }

            // If associative: ['from' => ..., 'to' => ...]
            $from = $range['from'] ?? null;
            $to = $range['to'] ?? null;

            if ($from && $to) {
                return $this->whereBetween('created_at', [$from, $to]);
            }
            if ($from) {
                return $this->where('created_at', '>=', $from);
            }
            if ($to) {
                return $this->where('created_at', '<=', $to);
            }
        }

        return $this;
    }

    /**
     * Filter by broadcast status
     *
     * @param  bool  $isBroadcast
     * @return Builder
     */
    public function isBroadcast($isBroadcast)
    {
        return $this->where('is_broadcast', $isBroadcast);
    }
}
