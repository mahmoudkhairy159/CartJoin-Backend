<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Subscription\App\Contracts\ApplicationCorrectionInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentsInterface;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Support\SubscriptionAmounts;
use Modules\SupportTicket\App\Services\SupportTicketAttachmentScanner;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class MerchantApplicationDocuments implements MerchantApplicationDocumentsInterface
{
    public function __construct(
        private MerchantApplicationDocumentRepositoryInterface $applications,
        private SupportTicketAttachmentScanner $scanner,
        private SubscriptionBillingRepositoryInterface $plans,
        private ApplicationCorrectionInterface $corrections,
    ) {}

    public function listForReviewer(int $applicationId, int $reviewerId): array
    {
        $this->applications->assignedApplication($applicationId, $reviewerId);

        return $this->applications->documentEntries($applicationId);
    }

    public function request(int $applicationId, int $reviewerId, string $type): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $type): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            $types = config('subscription.documents.types.'.($application->requested_mode === 2 ? 'marketplace' : 'store'), []);
            abort_unless(self::configured() && in_array($type, (array) $types, true), 422, __('subscription::app.document-policy-unavailable'));
            abort_unless(in_array($application->status, [ApplicationStatus::UNDER_REVIEW, ApplicationStatus::CHANGES_REQUESTED], true), 409);
            $this->applications->requestDocument($applicationId, (string) Str::uuid(), $type);

            return $this->applications->documentEntries($applicationId);
        }, 3);
    }

    public function listForApplicant(array $identity): array
    {
        return DB::transaction(function () use ($identity): array {
            $application = $this->corrections->verifiedApplicant($identity);

            if ($application === null) {
                return ['verified' => false];
            }
            $plan = $application->pending_offer_plan_id === null ? null : $this->plans->plan((int) $application->pending_offer_plan_id);

            return ['verified' => true, 'message' => $application->correction_message, 'documents' => $this->applications->documentEntries((int) $application->id),
                'offer' => $plan === null ? null : ['id' => $plan->id, 'name' => $plan->name, 'billing_cycle' => $plan->billing_cycle->value,
                    'currency_code' => $plan->currency_code, 'total' => SubscriptionAmounts::calculate($plan->price, $plan->is_test)['total']]];

        }, 3);
    }

    public function upload(array $identity, string $reference, UploadedFile $file): array
    {
        abort_unless(self::configured(), 503, __('subscription::app.document-policy-unavailable'));
        $result = DB::transaction(function () use ($identity, $reference, $file): ?array {
            $application = $this->corrections->verifiedApplicant($identity);
            if ($application === null) {
                return null;
            }
            $document = $this->applications->document((int) $application->id, $reference, true) ?? abort(404);
            abort_if($document->storage_key !== null, 409);
            $this->scanner->verify($file, 'file');
            $digest = hash_file('sha256', $file->getPathname());
            $key = Storage::disk('local')->putFileAs('merchant-application-documents', $file, (string) Str::uuid());
            abort_unless(is_string($key) && $digest !== false, 503);
            DB::afterRollBack(fn () => Storage::disk('local')->delete($key));
            $this->applications->recordUpload((int) $application->id, $reference, $key, $digest);

            return $this->applications->documentEntries((int) $application->id);
        });

        return $result ?? abort(422, __('subscription::lifecycle.invalid_owner_setup_code'));
    }

    public function review(int $applicationId, int $reviewerId, string $reference): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            $document = $this->applications->document($applicationId, $reference, true) ?? abort(404);
            abort_unless($document->storage_key !== null && $document->uploaded_at !== null, 409);
            $this->applications->verifyDocument($applicationId, $reference);
            $this->applications->logDocumentAccess($applicationId, $reviewerId, $reference, 'verified');

            return $this->applications->documentEntries($applicationId);
        }, 3);
    }

    public function updateHold(int $applicationId, int $reviewerId, string $reference, bool $hold): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference, $hold): array {
            $this->applications->assignedApplication($applicationId, $reviewerId);
            $this->applications->document($applicationId, $reference, true) ?? abort(404);
            $this->applications->holdDocument($applicationId, $reference, $hold);
            $this->applications->logDocumentAccess($applicationId, $reviewerId, $reference, $hold ? 'hold_placed' : 'hold_released');

            return $this->applications->documentEntries($applicationId);
        }, 3);
    }

    public function returnForReplacement(int $applicationId, int $reviewerId, string $reference): array
    {
        return DB::transaction(function () use ($applicationId, $reviewerId, $reference): array {
            $application = $this->applications->lock($applicationId);
            abort_unless((int) $application->reviewer_id === $reviewerId, 404);
            abort_unless(in_array($application->status, [ApplicationStatus::UNDER_REVIEW, ApplicationStatus::CHANGES_REQUESTED], true), 409);
            $document = $this->applications->document($applicationId, $reference, true) ?? abort(404);
            abort_if((bool) $document->legal_hold, 409);
            if ($document->storage_key !== null) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($document->storage_key));
            }
            $this->applications->resetDocument($applicationId, $reference);
            $this->applications->logDocumentAccess($applicationId, $reviewerId, $reference, 'returned');

            return $this->applications->documentEntries($applicationId);
        }, 3);
    }

    public function download(int $applicationId, int $reviewerId, string $reference): StreamedResponse
    {
        $this->applications->assignedApplication($applicationId, $reviewerId);
        $document = $this->applications->document($applicationId, $reference) ?? abort(404);
        abort_unless($document->storage_key !== null && Storage::disk('local')->exists($document->storage_key), 404);
        $this->applications->logDocumentAccess($applicationId, $reviewerId, $reference, 'downloaded');

        return Storage::disk('local')->download($document->storage_key, 'merchant-document', [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream',
        ]);
    }

    public function finish(int $applicationId, bool $approved): void
    {
        abort_if($approved && $this->applications->hasUnverifiedDocuments($applicationId), 422, __('subscription::app.document-review-required'));
        $days = (int) config('subscription.documents.retention_days');
        if ($days > 0) {
            $this->applications->beginDocumentRetention($applicationId, now()->addDays($days));
        }
    }

    public function purgeExpired(): void
    {
        foreach ($this->applications->expiredDocumentCandidates() as $candidate) {
            DB::transaction(function () use ($candidate): void {
                $applicationId = (int) $candidate->application_id;
                $document = $this->applications->document($applicationId, $candidate->reference, true);
                if ($document === null || $document->legal_hold || $document->storage_key === null
                    || $document->retention_ends_at === null || Carbon::parse($document->retention_ends_at)->isFuture()) {
                    return;
                }
                if (Storage::disk('local')->delete($document->storage_key)) {
                    $this->applications->clearExpiredFile($applicationId, $candidate->reference);
                }
            });
        }
    }

    private static function configured(): bool
    {
        return (int) config('subscription.documents.retention_days') > 0
            && filled(config('supportticket.attachment_scan_endpoint'));
    }
}
