<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Exceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SubscriptionRuleViolation extends ValidationException
{
    public function __construct(public readonly string $reason, string $field, string $message)
    {
        $validator = Validator::make([], []);
        $validator->errors()->add($field, $message);
        parent::__construct($validator);

        $this->response = response()->json([
            'success' => false,
            'statusCode' => 422,
            'message' => $message,
            'errors' => $this->errors(),
        ], 422);
    }

    public function errors(): array
    {
        return parent::errors() + ['code' => $this->reason];
    }
}
