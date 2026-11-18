<?php

declare(strict_types=1);

return [
    'document_types' => [1 => 'trade license', 2 => 'tax certificate', 3 => 'bank statement', 4 => 'identity document', 5 => 'other evidence'],
    'acl' => ['group' => 'Marketplace operations', 'show' => 'View marketplace operations', 'publish' => 'Publish store service policies', 'accept' => 'Accept workspace service policies', 'create' => 'Open vendor service cases', 'review' => 'Review and assign service cases', 'respond' => 'Respond to service cases and appeal warnings'],
    'errors' => [
        'publication_acceptance' => 'Before publishing, the vendor must read and accept store service policy version :version in this workspace.',
        'publication_document' => 'Before publishing, provide an approved, valid :type document with the expiry required by the store policy.',
        'not_found' => 'This record is unavailable in your workspace.',
        'invalid_kind' => 'Choose a supported case category.',
        'policy_changed' => 'A newer policy was published. Read the current version before accepting.',
        'reviewer_required' => 'An active store reviewer with case review permission is required.',
        'invalid_intent' => 'Choose a response or an appeal.',
        'appeal_unavailable' => 'There is no unappealed warning available for this case.',
        'case_closed' => 'This case is closed. Refresh to review its current state.',
        'invalid_outcome' => 'Choose a warning, resolution or dismissal.',
        'no_change' => 'Change the reviewer or due date before saving.',
        'revision_conflict' => 'This case changed. Refresh and review the latest response before saving.',
        'general_source' => 'General cases do not require a source record.',
        'source_required' => 'Select the related source record.',
        'not_cancelled' => 'The selected order has not been cancelled.',
        'target_required' => 'The order has no recorded late dispatch target eligible for review.',
        'invalid_clock' => 'Enter dispatch hours from 1 to 8760, or leave the clock disabled.',
        'invalid_document_types' => 'Choose valid, distinct document types.',
        'expiry_subset' => 'Expiry dates can be required only for required document types.',
        'scope_forbidden' => 'Your account cannot perform this operation.',
        'request_key' => 'A valid request identifier is required.',
        'invalid_text' => 'Enter text within the permitted length.',
        'invalid_date' => 'Enter a valid date and time.',
        'idempotency_conflict' => 'This request identifier was already used for different content.',
    ],
    'enums' => [
        'ServiceCaseResponseIntent' => ['reply' => 'Reply', 'appeal' => 'Appeal a warning'],
        'ServiceCaseStatus' => ['open' => 'Open', 'response_received' => 'Response received', 'warning' => 'Warning', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'],
        'ServiceCaseKind' => ['late_dispatch' => 'Late dispatch', 'cancellation' => 'Cancellation', 'document' => 'Document', 'general' => 'General'],
        'ServiceCaseEventKind' => ['opened' => 'Opened', 'response' => 'Response', 'appeal' => 'Appeal', 'review' => 'Review', 'assignment' => 'Assignment'],
        'OperationsActorType' => ['platform' => 'Platform team', 'tenant' => 'Store team', 'vendor' => 'Vendor team', 'system' => 'System', 'customer' => 'Customer', 'unknown' => 'Unrecorded actor'],
        'ServiceTargetReason' => ['monitored' => 'Monitored', 'no_policy' => 'No policy at confirmation', 'no_acceptance' => 'No accepted policy at confirmation', 'clock_disabled' => 'Dispatch clock disabled', 'no_confirmation_evidence' => 'Confirmation time unavailable'],
        'DispatchEvidence' => ['awaiting' => 'Awaiting whole-order dispatch', 'recorded' => 'Dispatch time recorded', 'time_unknown' => 'Dispatch time unavailable'],
    ],
];
