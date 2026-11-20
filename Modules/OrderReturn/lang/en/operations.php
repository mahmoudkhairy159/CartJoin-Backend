<?php

declare(strict_types=1);

return [
    'attachment-conflict' => 'This request key already identifies return tracking with different details.',
    'tracking-conflict' => 'This carrier and tracking number are already attached to the return.',
    'refund-credit-blocked' => 'This return cannot be reconciled while its own refund is active or its receipt is incomplete.',
    'refund-credit-mismatch' => 'The settled refund must match the received items, quantities, refund amount, and payment destination.',
    'refund-credit-linked' => 'Existing refund #:id was reconciled to this return. :reason',
    'refund-source-conflict' => 'An open return or a standalone refund already covers these items. Use the return or reconcile the existing refund.',
];
