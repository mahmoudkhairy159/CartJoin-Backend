<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;

final class PayoutActionKey
{
    public static function fromRequest(Request $request, ?string $fallback = null): string
    {
        $key = $request->header('Idempotency-Key') ?? $fallback;
        if (! is_string($key) || preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $key) !== 1) {
            self::reject(__('settlementpayout::app.errors.idempotency-key-required'));
        }
        if ($fallback !== null && $key !== $fallback) {
            self::reject(__('settlementpayout::app.errors.idempotency-key-mismatch'));
        }

        return $key;
    }

    private static function reject(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'errors' => ['idempotency_key' => [$message]],
            'message' => $message,
            'statusCode' => 422,
        ], 422));
    }
}
