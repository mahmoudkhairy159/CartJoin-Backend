<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\SettlementPayout\App\Contracts\StatementExportServiceInterface;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Http\Requests\StatementExportRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StatementExportController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly StatementExportServiceInterface $exports) {}

    public function store(StatementExportRequest $request): JsonResponse
    {
        [$type, $guard, $actorId] = $this->actor($request);
        $row = $this->exports->request($type, $guard, $actorId, $request->validated());

        return $this->successResponse(['job_id' => $row->public_id, 'status' => 'queued'],
            __('settlementpayout::app.settlements.export-queued'), 202);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        [$type, $guard, $actorId] = $this->actor($request);
        $row = $this->exports->status($type, $guard, $actorId, $id);
        $data = ['job_id' => $row->public_id, 'status' => $row->status->wireName(),
            'requested_at' => $row->created_at->toIso8601String(), 'expires_at' => $row->expires_at->toIso8601String(),
            'completed_at' => $row->status === StatementExportStatus::READY ? $row->updated_at->toIso8601String() : null];
        if ($row->status === StatementExportStatus::READY) {
            $data['download_url'] = route($guard.'.'.$type->resource().'.export-download', ['id' => $id], absolute: false);
        } elseif ($row->status === StatementExportStatus::FAILED) {
            $data['reason'] = $row->failure_reason;
        }

        return $this->successResponse($data)->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $id): BinaryFileResponse
    {
        [$type, $guard, $actorId] = $this->actor($request);

        return response()->download($this->exports->download($type, $guard, $actorId, $id), $type->resource().'-statement.csv', [
            'Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    private function actor(Request $request): array
    {
        $guard = $request->route('statement_guard');

        return [StatementExportType::from((int) $request->route('statement_type')), $guard, (int) $request->user($guard)->getAuthIdentifier()];
    }
}
