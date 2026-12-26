<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentsInterface;
use Modules\Subscription\App\Http\Requests\ApplicationDocumentRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ApplicationDocumentsController extends BillingController
{
    public function __construct(private readonly MerchantApplicationDocumentsInterface $documents)
    {
        $this->middleware(['auth:admin-api', 'permission:merchant-applications.documents'])
            ->only(['requestDocument', 'review', 'download', 'reviewerDocuments', 'hold', 'returnDocument']);
    }

    public function reviewerDocuments(int $id): JsonResponse
    {
        return $this->execute(fn () => $this->documents->listForReviewer($id, $this->reviewerId()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function requestDocument(ApplicationDocumentRequest $request, int $id): JsonResponse
    {
        return $this->execute(fn () => $this->documents->request($id, $this->reviewerId(), $request->validated('type')));
    }

    public function review(int $id, string $document): JsonResponse
    {
        return $this->execute(fn () => $this->documents->review($id, $this->reviewerId(), $document));
    }

    public function hold(ApplicationDocumentRequest $request, int $id, string $document): JsonResponse
    {
        return $this->execute(fn () => $this->documents->updateHold($id, $this->reviewerId(), $document, $request->boolean('hold')));
    }

    public function returnDocument(int $id, string $document): JsonResponse
    {
        return $this->execute(fn () => $this->documents->returnForReplacement($id, $this->reviewerId(), $document));
    }

    public function download(int $id, string $document): StreamedResponse
    {
        return $this->documents->download($id, $this->reviewerId(), $document);
    }

    public function listDocuments(ApplicationDocumentRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->documents->listForApplicant($request->validated()))->header('Cache-Control', 'no-store');
    }

    public function upload(ApplicationDocumentRequest $request, string $document): JsonResponse
    {
        return $this->execute(fn () => $this->documents->upload($request->validated(), $document, $request->file('file')))->header('Cache-Control', 'no-store');
    }

    private function reviewerId(): int
    {
        return (int) Auth::guard('admin-api')->id();
    }
}
