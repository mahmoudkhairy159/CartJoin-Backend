<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Exceptions;

use Modules\SettlementPayout\App\Enums\SettlementStatus;

class InvalidSettlementTransitionException extends SettlementPayoutException
{
    protected string $errorCode = 'settlement-payout.invalid-transition';

    public static function forApproval(SettlementStatus $current): self
    {
        $instance = new self(sprintf(
            'A settlement in status "%s" cannot be approved.',
            $current->value,
        ));
        $instance->errorCode = 'settlement-payout.invalid-transition.approve';

        return $instance;
    }

    public static function forDispute(SettlementStatus $current): self
    {
        $instance = new self(sprintf(
            'A settlement in status "%s" cannot be disputed.',
            $current->value,
        ));
        $instance->errorCode = 'settlement-payout.invalid-transition.dispute';

        return $instance;
    }

    public static function forResolve(SettlementStatus $current): self
    {
        $instance = new self(sprintf(
            'A settlement in status "%s" cannot be resolved.',
            $current->value,
        ));
        $instance->errorCode = 'settlement-payout.invalid-transition.resolve';

        return $instance;
    }

    protected function statusCode(): int
    {
        return 409;
    }
}
