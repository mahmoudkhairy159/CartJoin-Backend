<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\DemoAccountsSeeder;
use Modules\Vendor\App\Enums\VendorDocumentStatus;
use Modules\Vendor\App\Enums\VendorDocumentType;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorDocument;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * `vendor_documents` and `vendor_admin_invites` have zero seeder coverage
 * anywhere in the codebase today (grep confirms no seeder references
 * either table). This seeder adds one verified KYB document and one
 * pending staff invite for the showcase vendor:
 * - a tax certificate, already `APPROVED` (the vendor is seeded as an
 *   already-approved marketplace partner — see `ShowcaseCatalogSeeder`'s
 *   `ensureApprovedLink()` — so its KYB paperwork should read as cleared,
 *   not still pending);
 * - a pending invite for a prospective "Operations Staff" hire, issued by
 *   the demo vendor owner, not yet
 *   accepted (`accepted_at`/`revoked_at` both null).
 */
class ShowcaseVendorAdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $vendor) {
            $this->command?->warn('ShowcaseVendorAdminSeeder: anchor vendor not found.');

            return;
        }

        $ownerAdmin = VendorAdmin::withoutGlobalScopes()
            ->where('vendor_id', $vendor->id)
            ->where('email', DemoAccountsSeeder::VENDOR_EMAIL)
            ->first();

        if ($ownerAdmin === null) {
            $this->command?->warn('ShowcaseVendorAdminSeeder: run DemoAccountsSeeder first (owner admin not found).');

            return;
        }

        $document = VendorDocument::withoutGlobalScopes()->updateOrCreate(
            [
                'vendor_id' => $vendor->id,
                'type' => VendorDocumentType::TAX_CERTIFICATE->value,
            ],
            [
                'path' => 'vendor-documents/'.$vendor->slug.'/tax-certificate.pdf',
                'status' => VendorDocumentStatus::APPROVED->value,
            ]
        );

        $operationsRole = VendorRole::withoutGlobalScopes()
            ->where('vendor_id', $vendor->id)
            ->whereHas('translations', fn ($q) => $q->where('locale', 'en')->where('name', 'Operations Staff'))
            ->first();

        $inviteEmail = 'prospective.staff@nile-supplies.seed.test';
        $existingInvite = VendorAdminInvite::withoutGlobalScopes()
            ->where('vendor_id', $vendor->id)
            ->where('email', $inviteEmail)
            ->first();

        $invite = VendorAdminInvite::withoutGlobalScopes()->updateOrCreate(
            [
                'vendor_id' => $vendor->id,
                'email' => $inviteEmail,
            ],
            [
                'role_id' => $operationsRole?->id,
                'token_hash' => $existingInvite?->token_hash ?? hash('sha256', 'showcase-vendor-invite-'.$vendor->id.'-'.$inviteEmail.'-'.Str::random(16)),
                'expires_at' => Carbon::now()->addDays(7),
                'accepted_at' => null,
                'revoked_at' => null,
                'invited_by_type' => VendorAdmin::class,
                'invited_by_id' => $ownerAdmin->id,
            ]
        );

        $this->seedStatistics('ShowcaseVendorAdminSeeder', [
            'Vendor' => $vendor->slug,
            'Document id' => $document->id,
            'Document type' => 'TAX_CERTIFICATE',
            'Document status' => 'APPROVED',
            'Invite id' => $invite->id,
            'Invite email' => $invite->email,
            'Invite role' => $operationsRole?->name ?? 'none',
            'Invite accepted' => $invite->accepted_at === null ? 'no (pending)' : 'yes',
        ]);
    }
}
