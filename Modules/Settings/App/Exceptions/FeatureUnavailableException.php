<?php

declare(strict_types=1);

namespace Modules\Settings\App\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;

final class FeatureUnavailableException extends HttpResponseException
{
    public function __construct(public readonly string $feature, public readonly string $reason)
    {
        parent::__construct(response()->json([
            'data' => ['feature' => $feature, 'reason' => $reason],
            'success' => false,
            'statusCode' => 403,
            'message' => __('settings::feature_policies.reasons.'.$reason),
        ], 403));
    }
}
