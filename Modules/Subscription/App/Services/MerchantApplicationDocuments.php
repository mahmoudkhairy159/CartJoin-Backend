<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Support\PhoneNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Auth\App\Support\OtpHash;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Repositories\MerchantApplicationRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Support\SubscriptionAmounts;
use Modules\SupportTicket\App\Services\SupportTicketAttachmentScanner;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class MerchantApplicationDocuments
{
    public function __construct(
        private MerchantApplicationRepository $applications,
        private SupportTicketAttachmentScanner $scanner,
        private SubscriptionRepository $plans,
    ) {}

    public function listForReviewer(int $applicationId, int $reviewerId): array
    {
        $this->assigned($applicationId, $reviewerId);

        return $this->entries($applicationId);
    }

    public function request(int $applicationId, int $reviewerId, string $type): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $type): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            $types = config('subscription.documents.types.'.($application->requested_mode === 2 ? 'marketplace' : 'store'), []);
            abort_unless(self::configured() && in_array($type, (array) $types, true), 422, __('subscription::app.document-policy-unavailable'));
            abort_unless(in_array($application->status, [ApplicationStatus::UNDER_REVIEW, ApplicationStatus::CHANGES_REQUESTED], true), 409);
            DB::table('merchant_application_documents')->insertOrIgnore(['application_id' => $applicationId, 'reference' => (string) Str::uuid(),
                'type' => $type, 'created_at' => now(), 'updated_at' => now()]);

            return $this->entries($applicationId);
        }, 3);
    }

    public function listForApplicant(array $identity): array
    {
        return DB::transaction(function () use ($identity): array {
            $application = $this->verifiedApplicant($identity);

            if ($application === null) {
                return ['verified' => false];
            }
            $plan = $application->pending_offer_plan_id === null ? null : $this->plans->plan((int) $application->pending_offer_plan_id);

            return ['verified' => true, 'message' => $application->correction_message, 'documents' => $this->entries((int) $application->id),
                'offer' => $plan === null ? null : ['id' => $plan->id, 'name' => $plan->name, 'billing_cycle' => $plan->billing_cycle->value,
                    'currency_code' => $plan->currency_code, 'total' => SubscriptionAmounts::calculate($plan->price, $plan->is_test)['total']]];

        }, 3);
    }

    public function upload(array $identity, string $reference, UploadedFile $file): array
    {
        abort_unless(self::configured(), 503, __('subscription::app.document-policy-unavailable'));
        $result = DB::transaction(function () use ($identity, $reference, $file): ?array {
            $application = $this->verifiedApplicant($identity);
            if ($application === null) {
                return null;
            }
            $document = $this->document((int) $application->id, $reference);
            abort_if($document->storage_key !== null, 409);
            $this->scanner->verify($file, 'file');
            $digest = hash_file('sha256', $file->getPathname());
            $key = Storage::disk('local')->putFileAs('merchant-application-documents', $file, (string) Str::uuid());
            abort_unless(is_string($key) && $digest !== false, 503);
            DB::afterRollBack(fn () => Storage::disk('local')->delete($key));
            DB::table('merchant_application_documents')->where('id', $document->id)->update([
                'storage_key' => $key, 'sha256' => $digest, 'uploaded_at' => now(), 'updated_at' => now(),
            ]);

            return $this->entries((int) $application->id);
        });

        return $result ?? abort(422, __('subscription::lifecycle.invalid_owner_setup_code'));
    }

    public function review(int $applicationId, int $reviewerId, string $reference): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            $document = $this->document($applicationId, $reference);
            abort_unless($document->storage_key !== null && $document->uploaded_at !== null, 409);
            DB::table('merchant_application_documents')->where('id', $document->id)->update(['verified_at' => now(), 'updated_at' => now()]);
            $this->audit($applicationId, $reviewerId, $reference, 'verified');

            return $this->entries($applicationId);
        }, 3);
    }

    public function updateHold(int $applicationId, int $reviewerId, string $reference, bool $hold): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference, $hold): array {
            $this->assigned($applicationId, $reviewerId);
            $document = DB::table('merchant_application_documents')->where('application_id', $applicationId)
                ->where('reference', $reference)->lockForUpdate()->first() ?? abort(404);
            DB::table('merchant_application_documents')->where('id', $document->id)->update(['legal_hold' => (int) $hold]);
            $this->audit($applicationId, $reviewerId, $reference, $hold ? 'hold_placed' : 'hold_released');

            return $this->entries($applicationId);
        }, 3);
    }

    public function returnForReplacement(int $applicationId, int $reviewerId, string $reference): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            abort_unless(in_array($application->status, [ApplicationStatus::UNDER_REVIEW, ApplicationStatus::CHANGES_REQUESTED], true), 409);
            $document = $this->document($applicationId, $reference);
            abort_if((bool) $document->legal_hold, 409);
            if ($document->storage_key !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($document->storage_key));
            }
            DB::table('merchant_application_documents')->where('id', $document->id)->update([
                'storage_key' => null, 'sha256' => null, 'uploaded_at' => null, 'verified_at' => null, 'updated_at' => now(),
            ]);
            $this->audit($applicationId, $reviewerId, $reference, 'returned');

            return $this->entries($applicationId);
        }, 3);
    }

    public function download(int $applicationId, int $reviewerId, string $reference): StreamedResponse
    {
        $this->assigned($applicationId, $reviewerId);
        $document = $this->document($applicationId, $reference);
        abort_unless($document->storage_key !== null && Storage::disk('local')->exists($document->storage_key), 404);
        $this->audit($applicationId, $reviewerId, $reference, 'downloaded');

        return Storage::disk('local')->download($document->storage_key, 'merchant-document', [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream',
        ]);
    }

    public function finish(int $applicationId, bool $approved): void
    {
        $required = DB::table('merchant_application_documents')->where('application_id', $applicationId);
        abort_if($approved && (clone $required)->whereNull('verified_at')->exists(), 422, __('subscription::app.document-review-required'));
        $days = (int) config('subscription.documents.retention_days');
        if ($days > 0) {
            $required->whereNull('retention_ends_at')->update(['retention_ends_at' => now()->addDays($days)]);
        }
    }

    public function purgeExpired(): void
    {
        DB::table('merchant_application_documents')->where('legal_hold', 0)->whereNotNull('storage_key')
            ->where('retention_ends_at', '<=', now())->orderBy('id')->limit(50)->pluck('id')->each(function (int $id): void {
                DB::transaction(function () use ($id): void {
                    $document = DB::table('merchant_application_documents')->where('id', $id)->lockForUpdate()->first();
                    if ($document === null || $document->legal_hold || $document->storage_key === null
                        || $document->retention_ends_at === null || Carbon::parse($document->retention_ends_at)->isFuture()) {
                        return;
                    }
                    if (Storage::disk('local')->delete($document->storage_key)) {
                        DB::table('merchant_application_documents')->where('id', $id)->update(['storage_key' => null, 'sha256' => null]);
                    }
                });
            });
    }

    private function verifiedApplicant(array $identity): ?MerchantApplication
    {
        $phone = PhoneNormalizer::normalizePhone($identity['phone']) ?? '';
        $application = $this->applications->byReferenceAndPhone($identity['reference'], $phone, lock: true);
        if ($application?->status !== ApplicationStatus::CHANGES_REQUESTED || $application->correction_challenge !== $identity['challenge_id']
            || $application->correction_expires_at === null || Carbon::parse($application->correction_expires_at)->isPast()
            || (int) $application->correction_attempts >= 5) {
            return null;
        }
        if (! OtpHash::matches($identity['code'], $application->correction_code_hash)) {
            $application->increment('correction_attempts');

            return null;
        }

        return $application;
    }

    private function assigned(int $applicationId, int $reviewerId): MerchantApplication
    {
        return MerchantApplication::query()->where('source', MerchantApplication::SOURCE_PUBLIC_APPLICATION)
            ->where('reviewer_id', $reviewerId)->findOrFail($applicationId);
    }

    private function document(int $applicationId, string $reference): object
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->where('reference', $reference)->first() ?? abort(404);
    }

    private function entries(int $applicationId): array
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->orderBy('id')->get(['reference', 'type', 'uploaded_at', 'verified_at', 'legal_hold'])->all();
    }

    private static function configured(): bool
    {
        return (int) config('subscription.documents.retention_days') > 0
            && filled(config('supportticket.attachment_scan_endpoint'));
    }

    private function audit(int $applicationId, int $reviewerId, string $reference, string $action): void
    {
        DB::table('merchant_application_document_access')->insert([
            'application_id' => $applicationId, 'actor_id' => $reviewerId, 'reference' => $reference,
            'action' => $action, 'created_at' => now(),
        ]);
    }
}
