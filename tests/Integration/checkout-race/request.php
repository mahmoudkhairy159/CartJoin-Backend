<?php

declare(strict_types=1);

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

function checkoutRequest(string $path, array $headers, ?array $body = null, ?string $key = null, bool $drop = false): array
{
    $request = Request::create('/api/user/v1/'.$path, $body === null ? 'GET' : 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_TENANT_ID' => '1',
    ], json_encode($body, JSON_THROW_ON_ERROR));
    $request->headers->add($headers);
    if ($key !== null) {
        $request->headers->set('Idempotency-Key', $key);
    }

    Auth::forgetGuards();
    $kernel = app(Kernel::class);
    try {
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        check(DB::transactionLevel() === 0, "Open transaction after $path");

        $status = $response->getStatusCode();
        if (! in_array($status, [200, 201], true)) {
            $error = json_decode($response->getContent(), true);
            $fields = implode(',', array_keys((array) ($error['errors'] ?? [])));
            throw new RuntimeException("$path returned HTTP $status ($fields)");
        }

        // Discard the body at the transport boundary, before the caller can
        // see a checkout or invoice ID. Only the test knows the HTTP status.
        return [$status, $drop ? null : json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['data']];
    } finally {
        // As in a new HTTP process, no controller may retain a scoped
        // TenantContext from a previous simulated browser request.
        $request->route()?->flushController();
        app(TenantContextInterface::class)->end();
        app()->forgetScopedInstances();
    }
}
