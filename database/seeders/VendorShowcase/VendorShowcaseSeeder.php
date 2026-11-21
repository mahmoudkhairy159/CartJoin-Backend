<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;

/**
 * The "vendor showcase" scenario: one fully-populated, fully-cross-linked
 * tenant/vendor pair so every table in the schema — not just the ones the
 * per-module demo seeders happen to touch — has real, internally-consistent
 * rows a dashboard can render end-to-end.
 *
 * Anchors (see `ShowcaseCatalogSeeder` for why these two specifically):
 * - Tenant: `TEN001`, the Tawheed & Nour demo marketplace.
 * - Vendor: the demo vendor created by `VendorSeeder`.
 *
 * Runs last in `database/seeders/DatabaseSeeder.php`, after every per-module
 * demo seeder, and is purely additive: it never edits rows those seeders
 * created, only adds new ones scoped to this one tenant/vendor pair (every
 * product/order/etc. it creates is identifiable by a `showcase-` marker —
 * see each seeder's own doc comment for its exact marker), so it cannot
 * regress the other 52 demo tenants or introduce duplicate-key failures on
 * re-seed.
 *
 * This is the EARLY half, called from `DatabaseSeeder` right after the
 * native `OrderSeeder` (Layer 10) — before `InvoiceSeeder`, `PaymentSeeder`,
 * `RefundSeeder` and `CreditNoteSeeder` run. Those four generic seeders all
 * query broadly across every tenant/order (not just the ones the per-module
 * demo seeders created), so positioning the showcase orders here means they
 * get invoiced, paid, and — for the one seeded as `REFUNDED` — refunded and
 * credit-noted entirely by the codebase's own existing, bcmath-precise
 * logic, instead of this module re-implementing it and risking drift.
 *
 * See `VendorShowcaseFinaleSeeder` for the LATE half (commission,
 * settlement, vendor shipment, reviews, and everything else that needs
 * those generic seeders to have already run).
 *
 *   1. Catalog — tenant-vendor approval, vendor-owned products/variants/
 *                prices/inventory.
 *   2. Orders  — vendor-owned orders/items across the order lifecycle.
 */
class VendorShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ShowcaseCatalogSeeder::class,
            ShowcaseOrderSeeder::class,
        ]);
    }
}
