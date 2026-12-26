<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Vendor\App\Contracts\SellerApplicationRepositoryInterface;
use Modules\Vendor\App\Contracts\SellerApplicationsInterface;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Enums\SellerApplicationStatus as Status;

final class SellerApplications implements SellerApplicationsInterface
{
    public function __construct(
        private readonly SellerApplicationRepositoryInterface $applications,
        private readonly VendorServiceInterface $vendors,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    public function submit(array $data): void
    {
        $email = mb_strtolower(trim($data['email']));
        $proof = Str::random(48);
        DB::transaction(function () use ($data, $email, $proof): void {
            $application = $this->applications->lockSubmission($data, $email, (string) Str::uuid());
            if ((int) $application->status !== Status::VerificationRequired->value
                || ($application->challenge_hash !== null && now()->diffInSeconds($application->updated_at, true) < 60)) {
                return;
            }
            $this->applications->issueChallenge($data, $email, hash('sha256', $proof), now()->addMinutes(30));
            DB::afterCommit(fn () => Mail::raw(
                "Seller application verification / تأكيد طلب البائع\n\n{$proof}\n\n30 minutes / ٣٠ دقيقة",
                fn ($mail) => $mail->to($email)->subject('CartJoin seller application / طلب بائع'),
            ));
        }, 3);
    }

    public function verify(string $email, string $proof, string $password): void
    {
        if (! $this->applications->consumeChallenge(
            mb_strtolower(trim($email)), hash('sha256', $proof), Hash::make($password),
        )) {
            throw ValidationException::withMessages(['code' => __('vendor::seller.invalid-code')]);
        }
    }

    public function pending(): array
    {
        $page = $this->applications->pendingPage();

        return ['records' => $page->items(), 'last_page' => $page->lastPage()];
    }

    public function review(string $reference, bool $approve): void
    {
        DB::transaction(function () use ($reference, $approve): void {
            $application = $this->applications->lockPending($reference);
            $vendor = null;
            if ($approve) {
                if ($this->applications->identityExists($application->email, $application->phone)) {
                    throw ValidationException::withMessages(['email' => __('vendor::seller.identity-conflict')]);
                }
                $vendor = $this->vendors->createOne([
                    'email' => $application->email, 'phone' => $application->phone, 'is_active' => 1,
                    'en' => ['name' => $application->name_en], 'ar' => ['name' => $application->name_ar],
                ]);
                $this->applications->createOwner((int) $vendor->id, $application);
                $this->audit->recordTransactional(
                    null, 'vendor.seller_application_approved', $vendor, ['reference' => $reference], auth('admin-api')->user(),
                );
            }
            $this->applications->recordDecision(
                $reference, $approve ? Status::Approved : Status::Rejected, $vendor?->id, auth('admin-api')->id(),
            );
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
