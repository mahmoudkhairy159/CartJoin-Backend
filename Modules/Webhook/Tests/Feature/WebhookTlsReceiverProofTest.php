<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Services\WebhookDispatcherService;
use Modules\Webhook\App\Services\WebhookRecoveryService;
use Modules\Webhook\Tests\Feature\Concerns\BuildsWebhookFixtures;
use Modules\Webhook\Tests\Feature\Concerns\RunsUntransactedDatabase;
use Tests\TestCase;

/**
 * Proof that outbound webhook delivery speaks real HTTP over real TLS with a
 * verifiable certificate chain, and that a 503 leads to a due retry which
 * then delivers 2xx with byte-identical payload and signature identity.
 *
 * PRODUCTION POLICY IS UNCHANGED: SubscriberUrlValidator still demands public
 * HTTPS on 443 with public DNS answers pinned via CURLOPT_RESOLVE. The
 * test-only bridge is disclosed here: a loopback TLS listener (127.0.0.1,
 * child process, stopped in finally) answers for a synthetic public IP, and
 * this file's validator subclass — never production code — adds cURL
 * CURLOPT_CONNECT_TO so the pinned host:443 resolves to the loopback port.
 * TLS is NOT relaxed: the client verifies a generated test CA whose server
 * certificate carries the correct SAN.
 *
 * Keys/captures live only in the git-ignored .capture-runtime directory.
 */
final class WebhookTlsReceiverProofTest extends TestCase
{
    use BuildsWebhookFixtures;
    use RefreshDatabase;
    use RunsUntransactedDatabase {
        RunsUntransactedDatabase::refreshDatabase insteadof RefreshDatabase;
        RunsUntransactedDatabase::beginDatabaseTransaction insteadof RefreshDatabase;
    }

    private const RECEIVER_HOST = 'webhook-receiver.cartjoin.test';

    private const PINNED_PUBLIC_IP = '93.184.216.34';

    private static string $tlsDir;

    private static string $caPem;

    private static string $serverPem;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$tlsDir = dirname(__DIR__, 4).'/.capture-runtime/tls-receiver';
        self::$caPem = self::$tlsDir.'/ca.pem';
        self::$serverPem = self::$tlsDir.'/server.pem';

        if (! is_dir(self::$tlsDir)) {
            @mkdir(self::$tlsDir, 0770, true);
        }

        self::assertTrue(
            defined('CURLOPT_CONNECT_TO'),
            'ext-curl without CURLOPT_CONNECT_TO: the test-only transport bridge is unavailable.',
        );

        self::generateTestCertificates();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->refreshDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanWebhookTables();
        parent::tearDown();
    }

    public function test_real_tls_receiver_serves_503_then_due_retry_delivers_2xx_with_signature_identity(): void
    {
        $runDir = self::$tlsDir.'/run-'.bin2hex(random_bytes(4));
        @mkdir($runDir, 0770, true);
        $readyFile = $runDir.'/ready.json';
        $captureFile = $runDir.'/capture.jsonl';
        $listener = self::writeListenerScript($runDir.'/listener.php');

        $proc = proc_open(
            sprintf(
                '%s %s %s %s %s %s %d',
                escapeshellarg(PHP_BINARY),
                escapeshellarg($listener),
                escapeshellarg($readyFile),
                escapeshellarg($captureFile),
                escapeshellarg(self::$serverPem),
                escapeshellarg(self::RECEIVER_HOST),
                1, // one 503 before the 200
            ),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($proc, 'failed to spawn the loopback TLS listener child process');

        try {
            $ready = $this->waitForReadyFile($readyFile, $pipes);
            $this->assertArrayHasKey('port', $ready, 'listener reported: '.json_encode($ready));
            $port = (int) $ready['port'];
            $this->assertGreaterThan(0, $port);

            // Production validator stays untouched; the bridge is the test
            // subclass below (public DNS answer + CURLOPT_CONNECT_TO).
            $this->app->instance(
                SubscriberUrlValidator::class,
                new LoopbackBridgedValidator(self::PINNED_PUBLIC_IP, self::RECEIVER_HOST, $port),
            );
            Http::globalOptions(['verify' => self::$caPem]);

            $tenant = $this->webhookTenant();
            $webhook = $this->webhookFor($tenant, ['url' => 'https://'.self::RECEIVER_HOST.'/hook']);

            app(WebhookDispatcherService::class)->dispatch(
                'order.placed',
                ['order_id' => 77, 'total' => '250.00'],
                (int) $tenant->getKey(),
                'tls-proof:1',
            );

            $delivery = TenantWebhookDelivery::query()->sole()->refresh();
            $this->assertSame(TenantWebhookDeliveryStatus::FAILED, $delivery->status, 'first attempt must record the receiver 503');
            $this->assertSame(1, (int) $delivery->attempt_count);
            $this->assertSame(503, $delivery->http_status_code);
            $this->assertNotNull($delivery->next_retry_at);

            // Simulate the elapsed jittered schedule; recovery then re-drives
            // the delivery over the wire a second time.
            $delivery->update(['next_retry_at' => now()->subSeconds(1)]);
            app(WebhookRecoveryService::class)->dispatchDueDeliveries((int) $tenant->getKey());

            $delivery = $delivery->refresh();
            $this->assertSame(TenantWebhookDeliveryStatus::DELIVERED, $delivery->status);
            $this->assertSame(2, (int) $delivery->attempt_count);
            $this->assertSame(200, $delivery->http_status_code);
            $this->assertNull($delivery->next_retry_at);
        } finally {
            if (is_resource($proc)) {
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_terminate($proc);
                proc_close($proc);
            }
            Http::globalOptions([]);
        }

        $records = $this->readCaptures($captureFile);
        $this->assertCount(2, $records, 'receiver must have served exactly two requests');

        $secret = (string) $webhook->secret;
        $first = $records[0];
        $second = $records[1];

        $this->assertSame(503, $first['status_sent']);
        $this->assertSame(200, $second['status_sent']);

        foreach ($records as $index => $record) {
            $this->assertStringContainsString('ssl', strtolower((string) $record['stream_type']), "request $index was not served over TLS");
            $headers = $record['headers'];
            $body = base64_decode($record['body_b64'], true);

            $this->assertSame('POST /hook HTTP/1.1', $record['request_line']);
            $this->assertSame(self::RECEIVER_HOST, $headers['host'] ?? null, "request $index lost its Host header");
            $this->assertSame('order.placed', $headers['x-webhook-event'] ?? null);
            $this->assertSame((string) $delivery->public_id, $headers['x-webhook-delivery-id'] ?? null);
            $this->assertSame((string) $delivery->signature_timestamp, $headers['x-webhook-timestamp'] ?? null);
            $this->assertSame((string) $delivery->payload_body, $body, "request $index body differs from the stored immutable payload");
            $this->assertSame(
                hash_hmac('sha256', $headers['x-webhook-timestamp'].'.'.((string) $delivery->payload_body), $secret),
                $headers['x-webhook-signature'] ?? '',
                "request $index HMAC must be verifiable with the subscription secret",
            );
        }

        $this->assertSame($first['headers']['x-webhook-delivery-id'], $second['headers']['x-webhook-delivery-id']);
        $this->assertSame($first['headers']['x-webhook-timestamp'], $second['headers']['x-webhook-timestamp']);
        $this->assertSame($first['body_b64'], $second['body_b64']);
    }

    private static function generateTestCertificates(): void
    {
        $openssl = self::findOpenSslBinary();
        $caKey = self::$tlsDir.'/ca.key';
        $csr = self::$tlsDir.'/server.csr';
        $srvKey = self::$tlsDir.'/server.key';
        $srvPem = self::$tlsDir.'/server.crt';
        $ext = self::$tlsDir.'/san.cnf';

        file_put_contents($ext, implode("\n", [
            'basicConstraints=CA:FALSE',
            'keyUsage=digitalSignature,keyEncipherment',
            'extendedKeyUsage=serverAuth',
            'subjectAltName=DNS:'.self::RECEIVER_HOST,
        ]));

        $run = fn (string $args): int => self::runProcess(escapeshellarg($openssl).' '.$args);

        self::assertSame(0, $run('genrsa -out '.escapeshellarg($caKey).' 2048'), 'openssl genrsa (CA key) failed');
        self::assertSame(0, $run('req -x509 -new -key '.escapeshellarg($caKey).' -sha256 -days 3 -out '.escapeshellarg(self::$caPem).' -subj "/CN=CartJoin Webhook Test CA"'), 'openssl req (CA cert) failed');
        self::assertSame(0, $run('req -new -newkey rsa:2048 -nodes -keyout '.escapeshellarg($srvKey).' -out '.escapeshellarg($csr).' -subj "/CN='.self::RECEIVER_HOST.'"'), 'openssl req (server CSR) failed');
        self::assertSame(0, $run('x509 -req -in '.escapeshellarg($csr).' -CA '.escapeshellarg(self::$caPem).' -CAkey '.escapeshellarg($caKey).' -CAcreateserial -days 3 -sha256 -out '.escapeshellarg($srvPem).' -extfile '.escapeshellarg($ext)), 'openssl x509 (server sign) failed');

        file_put_contents(self::$serverPem, file_get_contents($srvPem).PHP_EOL.file_get_contents($srvKey));
        self::assertFileExists(self::$serverPem);
    }

    private static function findOpenSslBinary(): string
    {
        $candidates = [
            'C:/Program Files/Git/usr/bin/openssl.exe',
            'C:/Program Files/Git/mingw64/bin/openssl.exe',
            'openssl',
        ];
        foreach ($candidates as $candidate) {
            if ($candidate === 'openssl' || is_file($candidate)) {
                return $candidate;
            }
        }

        self::fail('No openssl binary found; cannot produce the test CA/server certificate.');
    }

    private static function runProcess(string $command): int
    {
        $proc = proc_open($command.' 2>&1', [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return -1;
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return $code;
    }

    private static function writeListenerScript(string $path): string
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
[$readyFile, $captureFile, $serverPem, $host, $plan503] = [$argv[1], $argv[2], $argv[3], $argv[4], (int) $argv[5]];
$ctx = stream_context_create(['ssl' => [
    'local_cert' => $serverPem,
    'verify_peer' => false,
    'verify_peer_name' => false,
    'allow_self_signed' => true,
]]);
$server = @stream_socket_server('ssl://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
if ($server === false) {
    file_put_contents($readyFile, (string) json_encode(['error' => $errstr]));
    exit(1);
}
$name = (string) stream_socket_get_name($server, false);
$port = (int) substr($name, (int) strrpos($name, ':') + 1);
file_put_contents($readyFile, (string) json_encode(['port' => $port]));
$total = $plan503 + 1;
for ($i = 0; $i < $total; $i++) {
    $client = @stream_socket_accept($server, 60);
    if ($client === false) {
        continue;
    }
    stream_set_timeout($client, 15);
    $raw = '';
    while (($line = fgets($client)) !== false) {
        $raw .= $line;
        if ($line === "\r\n") {
            break;
        }
    }
    $length = 0;
    if (preg_match('/Content-Length:\s*(\d+)/i', $raw, $m) === 1) {
        $length = (int) $m[1];
    }
    $body = '';
    while (strlen($body) < $length) {
        $chunk = fread($client, $length - strlen($body));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $body .= $chunk;
    }
    $status = $i < $plan503 ? 503 : 200;
    $meta = stream_get_meta_data($client);
    $respBody = $status === 200 ? '{"ok":true}' : '{"error":"temporarily unavailable"}';
    fwrite($client, "HTTP/1.1 $status Proof\r\nContent-Type: application/json\r\nContent-Length: ".strlen($respBody)."\r\nConnection: close\r\n\r\n".$respBody);
    fclose($client);
    file_put_contents($captureFile, (string) json_encode([
        'seq' => $i,
        'stream_type' => $meta['stream_type'],
        'crypto' => (bool) ($meta['crypto'] ?? false),
        'request_line' => strtok($raw, "\r\n") ?: '',
        'headers' => self_hh_parse_headers($raw),
        'body_b64' => base64_encode($body),
        'status_sent' => $status,
    ]).PHP_EOL, FILE_APPEND | LOCK_EX);
}
function self_hh_parse_headers(string $raw): array
{
    $headers = [];
    foreach (explode("\r\n", $raw) as $index => $line) {
        if ($index === 0 || ! str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower(trim($name))] = trim($value);
    }
    return $headers;
}
PHP;

        file_put_contents($path, $script);

        return $path;
    }

    /**
     * @param  array<int, resource>  $pipes
     * @return array<string, mixed>
     */
    private function waitForReadyFile(string $readyFile, array $pipes): array
    {
        $deadline = microtime(true) + 25;
        while (microtime(true) < $deadline) {
            if (is_file($readyFile)) {
                $decoded = json_decode((string) file_get_contents($readyFile), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            usleep(100_000);
        }

        $stderr = is_resource($pipes[2]) ? (string) stream_get_contents($pipes[2]) : '(no stderr)';

        return ['error' => 'listener never became ready: '.$stderr];
    }

    /** @return list<array<string, mixed>> */
    private function readCaptures(string $captureFile): array
    {
        $records = [];
        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            if (is_file($captureFile)) {
                $records = array_values(array_filter(array_map(
                    fn (string $line): ?array => json_decode($line, true),
                    file($captureFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
                )));
                if (count($records) >= 2) {
                    break;
                }
            }
            usleep(100_000);
        }

        return $records;
    }
}

/**
 * TEST-ONLY validator: deterministic public DNS answers for the synthetic
 * receiver host, plus a cURL CONNECT_TO bridge from the validated public
 * host:443 onto the loopback TLS listener. Production URL policy is untouched.
 */
final class LoopbackBridgedValidator extends SubscriberUrlValidator
{
    public function __construct(
        private readonly string $publicIp,
        private readonly string $host,
        private readonly int $loopbackPort,
    ) {}

    protected function resolveHost(string $host): array
    {
        return $host === $this->host ? [$this->publicIp] : [];
    }

    public function resolvePinnedDestination(string $url): array
    {
        $destination = parent::resolvePinnedDestination($url);
        $destination['curl'][CURLOPT_CONNECT_TO] = [
            sprintf('%s:%d:127.0.0.1:%d', $destination['host'], $destination['port'], $this->loopbackPort),
        ];

        return $destination;
    }
}
