// Shared sample; read the current review state before submitting a decision.
module.exports = {
  body: { idempotency_key: '{{productReviewRequestKey}}', expected_revision: '{{productReviewRevision}}', content_fingerprint: '{{productReviewFingerprint}}', message: 'I inspected the current catalog content and explained this decision.' },
  description: 'Read GET /product/products/{id}/review first. Set productReviewRevision and productReviewFingerprint from that response and productReviewRequestKey to a new UUID for this decision. Explain what was inspected or needs correction (10–4000 characters). Preserve the entire body, including UUID, for an interrupted retry. Changed-body replay or stale content returns409. No scope or actor fields are accepted.',
};
