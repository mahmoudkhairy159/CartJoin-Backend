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

    /*
    |--------------------------------------------------------------------------
    | Dispatch-inquiry unknown-attempt cap
    |--------------------------------------------------------------------------
    |
    | BE-4: the maintenance sweep runs a gateway refund inquiry for every
    | PENDING online leg older than ten minutes and settles/verifies it
    | automatically when the answer is definitive. Only after this many
    | consecutive UNKNOWN answers does the sweep open a human
    | reconciliation case (the lost-webhook dead letter).
    |
    */
    'dispatch_inquiry_max_attempts' => env('REFUND_DISPATCH_INQUIRY_MAX_ATTEMPTS', 6),

    /*
    |--------------------------------------------------------------------------
    | Settlement-proof storage disk
    |--------------------------------------------------------------------------
    |
    | BE-4: manual settlement proof files follow the payment-proof pattern —
    | a private disk (defaults to the same disk payments use), stored under
    | the refund-settlement-proofs prefix. The path is never exposed; the
    | API surface carries a boolean has_settlement_proof only.
    |
    */
    'proof_disk' => env('REFUND_PROOF_DISK', env('PAYMENT_PROOF_DISK', 'local')),
];
