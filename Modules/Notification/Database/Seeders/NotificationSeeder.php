<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Notification\App\Models\NotificationTopic;

/**
 * System notification topics used across Egyptian storefront demos.
 */
class NotificationSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $topics = [
            [
                'key' => 'order.placed',
                'name' => 'Order Placed',
                'description' => 'Fired when a customer places an order',
                'type' => 'order',
                'identifier' => 'order.placed',
            ],
            [
                'key' => 'order.shipped',
                'name' => 'Order Shipped',
                'description' => 'Fired when a shipment leaves the warehouse',
                'type' => 'order',
                'identifier' => 'order.shipped',
            ],
            [
                'key' => 'payment.succeeded',
                'name' => 'Payment Succeeded',
                'description' => 'Fired when payment clears (card / Fawry / COD confirmed)',
                'type' => 'payment',
                'identifier' => 'payment.succeeded',
            ],
            [
                'key' => 'promo.ramadan',
                'name' => 'Ramadan Promotions',
                'description' => 'Seasonal campaign topic for Egyptian storefronts',
                'type' => 'marketing',
                'identifier' => 'promo.ramadan',
            ],
        ];

        $created = 0;

        foreach ($topics as $topic) {
            $row = NotificationTopic::query()->firstOrCreate(
                ['key' => $topic['key']],
                [
                    'name' => $topic['name'],
                    'description' => $topic['description'],
                    'type' => $topic['type'],
                    'identifier' => $topic['identifier'],
                    'is_system' => 1,
                    'is_active' => 1,
                    'metadata' => ['locale_hints' => ['en', 'ar']],
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('NotificationSeeder', [
            'Topics created' => $created,
            'Topics in DB' => NotificationTopic::count(),
        ]);
    }
}
