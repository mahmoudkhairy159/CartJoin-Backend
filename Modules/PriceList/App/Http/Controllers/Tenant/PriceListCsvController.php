<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\PriceListCsvServiceInterface;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\PriceListCsvRevisionRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\StartPriceListCsvImportRequest;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCsvRunResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PriceListCsvController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly PriceListCsvServiceInterface $csv) {}

    public function startImport(StartPriceListCsvImportRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->csv->startImport($id, $request->expectedRevision(), $request->file('file')), 202);
    }

    public function showImport(int $id, string $import): JsonResponse
    {
        return $this->respond(fn () => $this->csv->showImport($id, $import));
    }

    public function applyImport(PriceListCsvRevisionRequest $request, int $id, string $import): JsonResponse
    {
        return $this->respond(fn () => $this->csv->applyImport($id, $import, $request->expectedRevision()));
    }

    public function startExport(PriceListCsvRevisionRequest $request, int $id): JsonResponse
    {
        return $this->respond(fn () => $this->csv->startExport($id, $request->expectedRevision()), 202);
    }

    public function showExport(int $id, string $export): JsonResponse
    {
        return $this->respond(fn () => $this->csv->showExport($id, $export));
    }

    public function download(int $id, string $export): StreamedResponse
    {
        $download = $this->csv->download($id, $export);

        return response()->streamDownload(static function () use ($download): void {
            echo $download['contents'];
        }, $download['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function respond(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse(new PriceListCsvRunResource($operation()), '', $status)
                ->header('Cache-Control', 'private, no-store');
        } catch (PriceListRevisionConflict $exception) {
            return response()->json([
                'data' => ['current_revision' => $exception->currentRevision],
                'message' => $exception->getMessage(),
                'success' => false,
                'statusCode' => 409,
            ], 409);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }
}
