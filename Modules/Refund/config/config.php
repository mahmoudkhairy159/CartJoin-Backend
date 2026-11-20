<?php

declare(strict_types=1);

return [
    'name' => 'Refund',

    /*
    |--------------------------------------------------------------------------
    | Effects-publication retry cap
    |--------------------------------------------------------------------------
    |
    | ReconcileRefundWork re-dispatches `RefundSucceeded` for every SUCCEEDED
    | refund whose effects never published. Without a cap a persistently
    | failing sync effect (loyalty recomputation, commission clawback)
    | re-queued the whole event every five minutes forever (BE-1).
    | Attempts are counted on refunds.effects_attempts with exponential
    | backoff on refunds.effects_last_attempt_at; once the cap is reached
    | publication stops and a refund_event_review reconciliation case is
    | opened as the dead letter.
    |
    */
    'effects_publish_max_attempts' => env('REFUND_EFFECTS_PUBLISH_MAX_ATTEMPTS', 10),
];
