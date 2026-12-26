<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\SellerApplicationRepositoryInterface;
use Modules\Vendor\App\Enums\SellerApplicationStatus as Status;
use Modules\Vendor\App\Models\SellerApplication;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

final class SellerApplicationRepository extends CustomBaseRepository implements SellerApplicationRepositoryInterface
{
    public function model(): string
    {
        return SellerApplication::class;
    }

    public function lockSubmission(array $data, string $email, string $reference): SellerApplication
    {
        SellerApplication::query()->insertOrIgnore([
            ...$data, 'email' => $email, 'reference' => $reference,
            'challenge_expires_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return SellerApplication::query()->where('email', $email)->lockForUpdate()->firstOrFail();
    }

    public function issueChallenge(array $data, string $email, string $challengeHash, DateTimeInterface $expiresAt): void
    {
        SellerApplication::query()->where('email', $email)->update([
            ...$data, 'email' => $email, 'challenge_hash' => $challengeHash, 'challenge_expires_at' => $expiresAt,
        ]);
    }

    public function consumeChallenge(string $email, string $challengeHash, string $passwordHash): bool
    {
        return SellerApplication::query()->where('email', $email)
            ->where('status', Status::VerificationRequired->value)->where('challenge_expires_at', '>', now())
            ->where('challenge_hash', $challengeHash)
            ->update(['status' => Status::Pending->value, 'challenge_hash' => null, 'password_hash' => $passwordHash]) === 1;
    }

    public function pendingPage(): LengthAwarePaginator
    {
        return SellerApplication::query()->where('status', Status::Pending->value)
            ->orderBy('id')->toBase()->paginate(25, ['reference', 'email', 'phone', 'owner_name', 'name_en', 'name_ar']);
    }

    public function lockPending(string $reference): SellerApplication
    {
        return SellerApplication::query()->where('reference', $reference)
            ->where('status', Status::Pending->value)->lockForUpdate()->firstOrFail();
    }

    public function identityExists(string $email, string $phone): bool
    {
        return DB::table('vendors')->where('email', $email)->orWhere('phone', $phone)->exists()
            || DB::table('vendor_admins')->where('email', $email)->orWhere('phone', $phone)->exists();
    }

    public function createOwner(int $vendorId, SellerApplication $application): void
    {
        $role = VendorRole::create([
            'vendor_id' => $vendorId, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            'en' => ['name' => 'Owner'], 'ar' => ['name' => 'المالك'],
        ]);
        $owner = new VendorAdmin;
        $owner->fill([
            'vendor_id' => $vendorId, 'role_id' => $role->id, 'email' => $application->email,
            'phone' => $application->phone, 'name' => $application->owner_name, 'is_owner' => 1, 'is_active' => 1,
        ]);
        // The application holds a one-way hash. The usual password setter hashes plain text.
        $owner->setRawAttributes($owner->getAttributes() + ['password' => $application->password_hash]);
        $owner->save();
    }

    public function recordDecision(string $reference, Status $status, ?int $vendorId, ?int $reviewerId): void
    {
        SellerApplication::query()->where('reference', $reference)->where('status', Status::Pending->value)
            ->update([
                'status' => $status->value, 'vendor_id' => $vendorId, 'password_hash' => null,
                'reviewed_by' => $reviewerId, 'reviewed_at' => now(),
            ]);
    }
}
