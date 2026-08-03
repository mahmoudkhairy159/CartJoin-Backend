<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a Vendor Admin attempts to create a label for a provider whose
 * `tenant_shipping_providers.vendor_label_purchase_enabled` flag is off
 * (REQ-048-001). Distinct from a not-found/ownership failure: a disabled flag
 * is a deliberate Tenant-Admin policy decision, not a missing resource, so the
 * Vendor controller maps this to a 403 "not permitted" response rather than
 * the 404 used for cross-scope access (Principle I anti-enumeration).
 */
class VendorLabelPurchaseDisabledException extends RuntimeException {}
