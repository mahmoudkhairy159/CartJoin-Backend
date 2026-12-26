<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Support\PhoneNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Support\OtpHash;
use Modules\Subscription\App\Contracts\ApplicationCorrectionInterface;
use Modules\Subscription\App\Contracts\ApplicationCorrectionRepositoryInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Jobs\SendApplicationCorrectionCode;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Support\ApplicationDuplicateKey;

final readonly class ApplicationCorrectionService implements ApplicationCorrectionInterface
{
    public function __construct(private ApplicationCorrectionRepositoryInterface $applications) {}

    public function challenge(string $reference, string $phone): array
    {
        $phone = PhoneNormalizer::normalizePhone($phone) ?? '';
        $id = (string) Str::uuid();

        return DB::transaction(function () use ($reference, $phone, $id): array {
            $application = $this->applications->byReferenceAndPhone($reference, $phone, lock: true);
            if ($application?->status !== ApplicationStatus::CHANGES_REQUESTED) {
                return ['challenge_id' => $id];
            }
            if ($application->correction_challenge !== null && $application->updated_at->gt(now()->subMinute())) {
                return ['challenge_id' => $application->correction_challenge];
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->applications->saveCorrection($application, ['correction_challenge' => $id, 'correction_code_hash' => OtpHash::make($code),
                'correction_attempts' => 0, 'correction_expires_at' => now()->addMinutes(10)]);
            SendApplicationCorrectionCode::dispatch((int) $application->id, $id, $code)->afterCommit();

            return ['challenge_id' => $id];
        }, 3);
    }

    public function verifiedApplicant(array $identity): ?MerchantApplication
    {
        $phone = PhoneNormalizer::normalizePhone($identity['phone']) ?? '';
        $application = $this->applications->byReferenceAndPhone($identity['reference'], $phone, lock: true);
        if ($application?->status !== ApplicationStatus::CHANGES_REQUESTED || $application->correction_challenge !== $identity['challenge_id']
            || $application->correction_expires_at === null || Carbon::parse($application->correction_expires_at)->isPast()
            || (int) $application->correction_attempts >= 5) {
            return null;
        }
        if (! OtpHash::matches($identity['code'], $application->correction_code_hash)) {
            $this->applications->recordCorrectionFailure($application);

            return null;
        }

        return $application;
    }

    public function resubmit(array $data): array
    {
        $result = DB::transaction(function () use ($data): ?array {
            $application = $this->verifiedApplicant($data);
            if ($application === null) {
                return null;
            }
            // Document requests and replacements acquire the same application lock.
            if ($this->applications->hasOutstandingUploads((int) $application->id)) {
                throw ValidationException::withMessages(['documents' => __('subscription::app.document-upload-required')]);
            }
            $offer = $application->pending_offer_plan_id;
            if ($offer !== null && (int) ($data['accept_offer_id'] ?? 0) !== (int) $offer) {
                throw ValidationException::withMessages(['accept_offer_id' => __('subscription::app.application-offer-required')]);
            }
            $this->applications->saveCorrection($application, [
                'pending_offer_plan_id' => null, 'correction_message' => null, 'accepted_offer_plan_id' => $offer ?? $application->accepted_offer_plan_id,
                'submission_snapshot' => $application->submission_snapshot ?? $application->only(['business_name', 'owner_name', 'phone', 'email', 'requested_mode']),
                'business_name' => $data['business_name'], 'owner_name' => $data['owner_name'], 'email' => $data['email'] ?? null,
                'duplicate_key' => ApplicationDuplicateKey::make($data['business_name'], $application->phone),
                'revision' => $application->revision + 1, 'status' => ApplicationStatus::SUBMITTED,
                'reviewer_id' => null, 'correction_challenge' => null, 'correction_code_hash' => null, 'correction_expires_at' => null,
            ]);
            $this->applications->review($application, null, __('subscription::app.application-resubmitted'));

            return ['status' => $application->status->value];
        }, 3);

        return $result ?? throw ValidationException::withMessages(['code' => __('subscription::lifecycle.invalid_owner_setup_code')]);
    }
}
