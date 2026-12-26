<?php

declare(strict_types=1);

namespace App\Traits;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

trait ApiResponseTrait
{
    /**
     * Send a success response with data, message, and status statusCode.
     *
     * @param  mixed  $data
     * @param  string  $message
     * @param  int  $statusCode
     * @return JsonResponse
     */
    public function successResponse($data, $message = '', $statusCode = 200)
    {
        $response = ['data' => ApiPagination::normalize($data)];
        $response['success'] = true;
        $response['statusCode'] = $statusCode;
        if (! empty($message)) {
            $response['message'] = $message;
        }

        return response()->json($response, $statusCode);
    }

    /**
     * Send an error response with errors list, message, and status statusCode.
     *
     * @param  array|string  $errors
     * @param  string  $message
     * @param  int  $statusCode
     * @return JsonResponse
     */
    public function errorResponse($errors = [], $message = '', $statusCode = 400)
    {
        $response = ['message' => $message];
        $response['success'] = false;
        $response['statusCode'] = $statusCode;
        if (! empty($errors)) {
            $response['errors'] = is_array($errors) ? $errors : [$errors];
        }

        return response()->json($response, $statusCode);
    }

    /**
     * Send a message response with a message and status statusCode.
     *
     * @param  string  $message
     * @param  bool  $success
     * @param  int  $statusCode
     * @return JsonResponse
     */
    public function messageResponse($message, $success = true, $statusCode = 200)
    {
        $response = ['message' => $message];
        $response['statusCode'] = $statusCode;
        // Always emitted, like `successResponse()` and `errorResponse()` do.
        // The `! empty()` guard this replaces meant `false` was dropped, so a
        // rejection sent `{message, statusCode}` with no `success` key at all —
        // the one envelope shape the documented contract does not allow, from
        // the one helper of the three that reports failure without an `errors`
        // list.
        $response['success'] = (bool) $success;

        return response()->json($response, $statusCode);
    }

    /** Keep unexpected details out of the envelope and link it to a safe diagnostic. */
    protected function operationFailure(Throwable $error, int $statusCode = 500, ?string $message = null): JsonResponse
    {
        $reference = (string) Str::uuid();
        Log::error('API operation failed.', [
            'reference' => $reference,
            'route' => request()->route()?->getName(),
            'exception_type' => $error::class,
        ]);

        return $this->errorResponse([], $message ?? __('basemodule::app.something-went-wrong'), $statusCode)
            ->header('X-Error-Reference', $reference);
    }
}
