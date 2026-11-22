<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Enums\SellerApplicationStatus as Status;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

final class SellerApplications
{
    public function submit(array $data): void
    {
        $email = mb_strtolower(trim($data['email']));
        $proof = Str::random(48);
        DB::transaction(function () use ($data, $email, $proof): void {
            $rows = DB::table('seller_applications');
            $rows->insertOrIgnore([
                ...$data, 'email' => $email, 'reference' => (string) Str::uuid(),
                'challenge_expires_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $application = $rows->where('email', $email)->lockForUpdate()->firstOrFail();
            if ((int) $application->status !== Status::VerificationRequired->value
                || ($application->challenge_hash !== null && now()->diffInSeconds($application->updated_at, true) < 60)) {
                return;
            }
            $rows->update([...$data, 'email' => $email, 'challenge_hash' => hash('sha256', $proof),
                'challenge_expires_at' => now()->addMinutes(30), 'updated_at' => now()]);
            DB::afterCommit(fn () => Mail::raw(
                "Seller application verification / تأكيد طلب البائع\n\n{$proof}\n\n30 minutes / ٣٠ دقيقة",
                fn ($mail) => $mail->to($email)->subject('CartJoin seller application / طلب بائع'),
            ));
        }, 3);
    }

    public function verify(string $email, string $proof, string $password): void
    {
        $updated = DB::table('seller_applications')->where('email', mb_strtolower(trim($email)))
            ->where('status', Status::VerificationRequired->value)->where('challenge_expires_at', '>', now())
            ->where('challenge_hash', hash('sha256', $proof))
            ->update(['status' => Status::Pending->value, 'challenge_hash' => null, 'password_hash' => Hash::make($password), 'updated_at' => now()]);
        if ($updated !== 1) {
            throw ValidationException::withMessages(['code' => __('vendor::seller.invalid-code')]);
        }
    }

    public function pending(): array
    {
        $page = DB::table('seller_applications')->where('status', Status::Pending->value)
            ->orderBy('id')->paginate(25, ['reference', 'email', 'phone', 'owner_name', 'name_en', 'name_ar']);

        return ['records' => $page->items(), 'last_page' => $page->lastPage()];
    }

    public function review(string $reference, bool $approve): void
    {
        DB::transaction(function () use ($reference, $approve): void {
            $query = DB::table('seller_applications')->where('reference', $reference)->where('status', Status::Pending->value);
            $application = $query->lockForUpdate()->firstOrFail();
            $vendor = null;
            if ($approve) {
                if (DB::table('vendors')->where('email', $application->email)->orWhere('phone', $application->phone)->exists()
                    || DB::table('vendor_admins')->where('email', $application->email)->orWhere('phone', $application->phone)->exists()) {
                    throw ValidationException::withMessages(['email' => __('vendor::seller.identity-conflict')]);
                }
                $vendor = app(VendorServiceInterface::class)->createOne([
                    'email' => $application->email, 'phone' => $application->phone, 'is_active' => 1,
                    'en' => ['name' => $application->name_en], 'ar' => ['name' => $application->name_ar],
                ]);
                $role = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
                    'en' => ['name' => 'Owner'], 'ar' => ['name' => 'المالك']]);
                $owner = new VendorAdmin;
                $owner->fill(['vendor_id' => $vendor->id, 'role_id' => $role->id, 'email' => $application->email,
                    'phone' => $application->phone, 'name' => $application->owner_name, 'is_owner' => 1, 'is_active' => 1]);
                $owner->setRawAttributes($owner->getAttributes() + ['password' => $application->password_hash]);
                $owner->save();
                app(\Modules\AuditLog\App\Contracts\AuditLogServiceInterface::class)->recordTransactional(
                    null, 'vendor.seller_application_approved', $vendor, ['reference' => $reference], auth('admin-api')->user(),
                );
            }
            $query->update(['status' => $approve ? Status::Approved->value : Status::Rejected->value,
                'vendor_id' => $vendor?->id, 'password_hash' => null, 'reviewed_by' => auth('admin-api')->id(),
                'reviewed_at' => now(), 'updated_at' => now()]);
            DB::afterCommit(function () use ($approve, $application): void {
                try {
                    Mail::raw(
                        $approve
                            ? "Your seller application was approved. Sign in to the vendor dashboard.\nتمت الموافقة على طلبك. سجّل الدخول إلى لوحة البائع."
                            : "Your seller application was reviewed and declined.\nتمت مراجعة طلب البائع ورفضه.",
                        fn ($mail) => $mail->to($application->email)->subject('CartJoin seller application decision / قرار طلب البائع'),
                    );
                } catch (\Throwable $error) {
                    Log::warning('Could not send seller application decision.', [
                        'reference' => $application->reference, 'error_class' => $error::class,
                    ]);
                }
            });
        }, 3);
    }
}
