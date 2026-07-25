<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Keeps documentation/postman/*.postman_collection.json honest for the
 * Notification module across all four guards.
 *
 * The repo already ships documentation/postman/_verify_routes.cjs, but it needs
 * a live `php artisan route:list --json` dump (and therefore a migrated
 * database) to run. This test performs the same check for the Notification
 * surfaces inside the normal suite, so a route rename or a removed endpoint
 * fails CI instead of silently rotting the published collections.
 */
class PostmanCollectionMatchesRoutesTest extends TestCase
{
    /**
     * Collection file => the api prefix its {{...Url}} variable expands to.
     */
    private const COLLECTIONS = [
        'Admin APIs' => 'api/admin/',
        'Tenant APIs' => 'api/tenant/',
        'User APIs' => 'api/user/',
        'Vendor APIs' => 'api/vendor/',
    ];

    public function test_every_documented_notification_request_matches_a_real_route(): void
    {
        $real = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $real[$method.' '.$this->normalize($route->uri())] = true;
            }
        }

        $documented = $this->documentedNotificationRequests();

        $this->assertNotEmpty($documented, 'Expected the collections to document notification endpoints.');

        $missing = array_values(array_filter(
            $documented,
            fn (string $request) => ! isset($real[$this->normalizeDocumented($request)])
        ));

        $this->assertSame(
            [],
            $missing,
            "These Postman requests do not match any registered route:\n".implode("\n", $missing)
        );
    }

    public function test_the_removed_test_endpoint_is_no_longer_documented(): void
    {
        foreach ($this->documentedNotificationRequests() as $request) {
            $this->assertStringNotContainsString(
                'notifications/test',
                $request,
                'The debug-only POST /notifications/test endpoint was removed and must not stay in the collections.'
            );
        }
    }

    public function test_the_vendor_collection_documents_the_vendor_inbox(): void
    {
        $vendorRequests = array_filter(
            $this->documentedNotificationRequests(),
            fn (string $request) => str_contains($request, 'api/vendor/')
        );

        $this->assertNotEmpty($vendorRequests, 'Vendor APIs collection must document the vendor notification inbox.');
        $this->assertContains('GET api/vendor/v1/notifications', $vendorRequests);
        $this->assertContains('GET api/vendor/v1/notifications/topics', $vendorRequests);
    }

    /**
     * Every "METHOD uri" pair mentioning notifications, across all collections.
     *
     * @return array<int, string>
     */
    private function documentedNotificationRequests(): array
    {
        $requests = [];

        foreach (self::COLLECTIONS as $file => $prefix) {
            $path = base_path("documentation/postman/{$file}.postman_collection.json");
            $this->assertFileExists($path);

            $collection = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            $this->collect($collection['item'] ?? [], $prefix, $requests);
        }

        return $requests;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, string>  $requests
     */
    private function collect(array $items, string $prefix, array &$requests): void
    {
        foreach ($items as $item) {
            if (isset($item['item'])) {
                $this->collect($item['item'], $prefix, $requests);

                continue;
            }

            $raw = explode('?', (string) ($item['request']['url']['raw'] ?? ''))[0];

            if (! str_contains(strtolower($raw), 'notification')) {
                continue;
            }

            $uri = preg_replace('/^\{\{\w+Url\}\}\//', $prefix, $raw);

            $requests[] = $item['request']['method'].' '.$uri;
        }
    }

    /**
     * Collapse route parameters so `{id}` and `:id` compare equal.
     */
    private function normalize(string $uri): string
    {
        return preg_replace('/\{[^}]+\}/', '*', trim($uri, '/'));
    }

    private function normalizeDocumented(string $request): string
    {
        [$method, $uri] = explode(' ', $request, 2);

        return $method.' '.preg_replace('#:[^/]+#', '*', trim($uri, '/'));
    }
}
