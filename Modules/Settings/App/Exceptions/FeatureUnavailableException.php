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
            'message' => str_starts_with($feature, 'tenant.')
                ? __('settings::feature_policies.reasons.'.$reason)
                : __('settings::feature_policies.action_unavailable'),
        ], 403, ['Cache-Control' => 'private, no-store']));
    }
}
