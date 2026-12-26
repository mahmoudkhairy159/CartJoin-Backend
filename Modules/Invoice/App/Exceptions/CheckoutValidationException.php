<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Exceptions;

use RuntimeException;

class CheckoutValidationException extends RuntimeException
{
    public static function conflict(string $reason = 'checkout_changed'): self
    {
        return new self(['code' => $reason], __('invoice::app.checkout.recover'), 409);
    }

    /**
     * @param  array  $errors  Associative array of field => message validation errors.
     */
    public function __construct(
        public readonly array $errors = [],
        string $message = 'Checkout validation failed.',
        int $code = 422,
        ?\Throwable $previous = null,
        public readonly ?array $quote = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
