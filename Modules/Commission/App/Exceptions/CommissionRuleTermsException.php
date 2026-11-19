<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

final class CommissionRuleTermsException extends CommissionConfigurationException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }

    public static function invalid(string $field, string $reason): self
    {
        return new self($field, __('commission::app.errors.'.$reason));
    }

    protected function errorKey(): string
    {
        return $this->field;
    }
}
