<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| RecommendationEngine configuration
|--------------------------------------------------------------------------
|
| Tunables for the recommendation rails: cache TTLs, recently-viewed list
| cap/TTL, nightly-job scoring weights, and rolling windows. All values are
| defaults; override per-environment as needed.
|
| Rails are served from cache (`Cache::remember`), but correctness never
| depends on cache freshness — RecommendationEligibilityChecker re-validates
| every candidate against live product/vendor/stock state on each serve.
|
*/

return [

    // Capped, deduped Redis list of recently-viewed product ids per (tenant, user|session).
    'recently_viewed' => [
        'cap' => (int) env('RECOMMENDATION_RECENTLY_VIEWED_CAP', 50),
        // Seconds — 30 days.
        'ttl' => (int) env('RECOMMENDATION_RECENTLY_VIEWED_TTL', 30 * 24 * 60 * 60),
    ],

    // Per-rail response cache TTL (seconds). 0 disables caching for a rail.
    'cache' => [
        'ttls' => [
            'related' => (int) env('RECOMMENDATION_CACHE_RELATED_TTL', 30 * 60),
            'frequently_bought' => (int) env('RECOMMENDATION_CACHE_FBT_TTL', 60 * 60),
            'trending' => (int) env('RECOMMENDATION_CACHE_TRENDING_TTL', 60 * 60),
            'recently_viewed' => (int) env('RECOMMENDATION_CACHE_RECENTLY_VIEWED_TTL', 5 * 60),
            'personalized' => (int) env('RECOMMENDATION_CACHE_PERSONALIZED_TTL', 5 * 60),
            'bestseller' => (int) env('RECOMMENDATION_CACHE_BESTSELLER_TTL', 60 * 60),
        ],
        // Default number of candidates to fetch before serve-time filtering.
        'candidate_buffer' => (int) env('RECOMMENDATION_CANDIDATE_BUFFER', 3),
    ],

    // Default response sizes.
    'limits' => [
        'related' => 8,
        'frequently_bought' => 5,
        'trending' => 10,
        'recently_viewed' => 10,
        'personalized' => 10,
        'bestseller' => 10,
    ],

    // RelatedProductsJob scoring weights (content similarity).
    'related' => [
        'primary_category_weight' => 10.0,
        'shared_category_weight' => 5.0,
        'shared_attribute_value_weight' => 1.0,
    ],

    // FrequentlyBoughtTogetherJob — orders counted as "purchased together".
    'fbt' => [
        // Order statuses considered a confirmed purchase.
        'order_statuses' => ['confirmed', 'processing', 'shipped', 'delivered'],
        'payment_status' => 'paid',
        'min_co_occurrence' => (int) env('RECOMMENDATION_FBT_MIN_CO_OCCURRENCE', 1),
    ],

    // Rolling windows for sales-based rails (days).
    'windows' => [
        'trending' => (int) env('RECOMMENDATION_TRENDING_WINDOW_DAYS', 14),
        'bestseller' => (int) env('RECOMMENDATION_BESTSELLER_WINDOW_DAYS', 30),
        'personalized_history' => (int) env('RECOMMENDATION_PERSONALIZED_HISTORY_DAYS', 365),
    ],

    // TrendingJob recency-decay factor applied to sales velocity.
    'trending' => [
        'decay' => (float) env('RECOMMENDATION_TRENDING_DECAY', 0.85),
    ],
];
