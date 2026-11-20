<?php

declare(strict_types=1);

return [
    'original_tender_required' => 'Refund this order to its original payment methods so the gift-card value is restored correctly.',
    'purchase_finance_review' => 'Resolve the open purchase finance review before changing this gift card.',
    'issue' => 'Issue',
    'adjust' => 'Adjust',
    'cancel' => 'Cancel',
    'pending' => 'Pending',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    'approval_required' => 'The request is waiting for another staff member to review it.',
    'separate_reviewer' => 'The requester cannot review their own gift-card approval.',
    'approval_already_reviewed' => 'This approval has already been reviewed.',
    'approval_conflict' => 'This approval reference was already used with different details.',
    'approval_stale' => 'The card changed after the request was created. Review it and submit a new request.',
    'denominations_outside_limits' => 'Every denomination must fall between the minimum and maximum amounts.',
    'acl_approve' => 'Review gift-card approval requests',
    'acl_resume' => 'Resume gift cards',
    'reservation_conflict' => 'This reservation reference was already used with different details.',
    'ledger_conflict' => 'This transaction reference was already used with different details.',
    'capture_amount_mismatch' => 'Gift card redemptions do not match the order tender.',
    'refund_allocation_conflict' => 'The gift-card refund allocation needs finance review.',
    'refund_card_unavailable' => 'The gift-card refund needs finance review because a card cannot receive it.',
    'settlement_retry_queued' => 'The gift-card settlement retry is queued.',
    'settlement_retry_note' => 'Gift-card settlement retry requested. Reason: :reason',
];
