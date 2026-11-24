<?php

declare(strict_types=1);

return [
    'invoice_total_unsupported' => 'The total exceeds the supported billing amount.',
    'automatic_card_unavailable' => 'No saved card was verified for this invoice. Pay with an eligible card and save it in Paymob checkout.',
    'plan_draft_changed' => 'The draft changed or a newer version is already published.',
    'early_renewal_unavailable' => 'Early renewal is unavailable for this subscription.',
    'prepaid_renewal' => 'The next term is already paid. Contact support to change it.',
    'offer_unavailable' => 'This offer is unavailable. Refresh the plans and choose an available offer.',
    'marketplace_offer_required' => 'Choose an eligible Marketplace offer for a multi-vendor store.',
    'higher_version_required' => 'Create a higher plan version.',
    'supported_phone_required' => 'Enter a supported phone number.',
    'application_key_reused' => 'This request key was used with different application details.',
    'reviewed_quote_required' => 'Use a reviewed change quote for an existing subscription.',
    'reconcile_provisioning_first' => 'Reconcile the paid provisioning exception first.',
    'revoke_cancellation_first' => 'Revoke the scheduled cancellation before requesting a plan change.',
    'resolve_renewal_first' => 'Resolve the current renewal invoice first.',
    'plan_already_active' => 'This plan version is already active.',
    'quote_key_reused' => 'This key was already used for another quote.',
    'quote_already_confirmed' => 'This quote was already confirmed.',
    'quote_expired' => 'This quote expired. Request a fresh quote.',
    'quote_outdated' => 'The subscription changed. Review a fresh quote.',
    'resolve_change_invoice_first' => 'Resolve or void the existing unpaid change invoice first.',
    'invoice_stale' => 'This invoice can no longer be paid. Refresh billing to review your renewal or request a fresh plan quote.',
    'test_payment_unavailable' => 'Test payments are available only for test invoices in local and testing environments.',
    'live_unavailable' => 'Live payment is unavailable for this invoice.',
    'live_review' => 'Payment setup is pending or requires review. Refresh billing before retrying.',
    'live_email_required' => 'Verify your billing contact email before starting checkout.',
];
