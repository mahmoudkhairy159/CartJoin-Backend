<?php

declare(strict_types=1);

return [
    'tenant_attempts_per_minute' => (int) env('GIFT_CARD_PROOF_TENANT_LIMIT', 180),
    'network_attempts_per_minute' => (int) env('GIFT_CARD_PROOF_NETWORK_LIMIT', 30),
    'failed_proofs_per_window' => (int) env('GIFT_CARD_PROOF_FAILURE_THRESHOLD', 12),
    'failed_proofs_per_tenant_window' => (int) env('GIFT_CARD_TENANT_FAILURE_THRESHOLD', 60),
    'redemptions_per_hour' => (int) env('GIFT_CARD_REDEMPTION_VELOCITY_THRESHOLD', 8),
    'issuance_per_hour' => (int) env('GIFT_CARD_ISSUANCE_VELOCITY_THRESHOLD', 20),
    'proof_retention_days' => (int) env('GIFT_CARD_PROOF_RETENTION_DAYS', 14),
    'escalation_hours' => (int) env('GIFT_CARD_ALERT_ESCALATION_HOURS', 4),
];
