<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Seo\App\Contracts\SeoRedirectDiagnosticsInterface;
use Modules\Seo\App\Contracts\SeoRedirectServiceInterface;
use Modules\Seo\App\Contracts\StorefrontRedirectResolverInterface;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Http\Requests\Tenant\SeoRedirect\BulkSeoRedirectsRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoRedirect\ImportSeoRedirectsRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoRedirect\TestSeoRedirectRequest;
use Modules\Seo\App\Support\RedirectUrl;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SeoRedirectToolsController extends Controller
{
    use ApiResponseTrait;

    private const LEGACY_COLUMNS = ['from_path', 'to_path', 'type', 'is_active'];

    private const COLUMNS = [...self::LEGACY_COLUMNS, 'target_product_id'];

    public function __construct(
        private readonly TenantContextInterface $tenants,
        private readonly SeoRedirectServiceInterface $rules,
        private readonly StorefrontRedirectResolverInterface $redirects,
        private readonly SeoRedirectDiagnosticsInterface $diagnostics,
    ) {
        $this->middleware('tenantPermission:seo.redirects.manage');
    }

    public function test(TestSeoRedirectRequest $request): JsonResponse
    {
        $path = $request->validated('path');
        if (strlen($path) > 8192 || RedirectUrl::relative($path) === null) {
            throw new SeoValidationException(__('seo::app.errors.invalid-redirect-source'), 'invalid_source');
        }
        $redirect = $this->redirects->resolve($this->tenantId(), $path);

        return $redirect === null
            ? $this->errorResponse(message: __('seo::app.errors.not-found'), statusCode: 404)
            : $this->successResponse($redirect);
    }

    public function bulk(BulkSeoRedirectsRequest $request): JsonResponse
    {
        $affected = $this->rules->bulk(
            $this->tenantId(),
            array_map(intval(...), $request->validated('ids')),
            $request->validated('action'),
        );

        return $this->successResponse(['affected' => $affected]);
    }

    public function import(ImportSeoRedirectsRequest $request): JsonResponse
    {
        $rows = $this->readCsv($request->file('file')->getPathname());

        return $this->successResponse($this->rules->import($this->tenantId(), $rows, $request->boolean('dry_run')));
    }

    public function export(): StreamedResponse
    {
        $tenantId = $this->tenantId();

        return response()->streamDownload(function () use ($tenantId): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, self::COLUMNS, escape: '');
            foreach ($this->rules->export($tenantId) as $rule) {
                fputcsv($stream, [
                    $this->spreadsheetCell($rule->from_path),
                    $this->spreadsheetCell($rule->authored_to_path ?? ($rule->target_product_id === null ? $rule->to_path : '')),
                    $rule->type->value,
                    (int) $rule->is_active,
                    $rule->target_product_id,
                ], escape: '');
            }
            fclose($stream);
        }, 'seo-redirects.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function diagnostics(): JsonResponse
    {
        return $this->successResponse($this->diagnostics->report($this->tenantId()));
    }

    private function readCsv(string $path): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw $this->invalidCsv();
        }
        try {
            $header = fgetcsv($stream, escape: '');
            if ($header === false) {
                throw $this->invalidCsv();
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            if ($header !== self::COLUMNS && $header !== self::LEGACY_COLUMNS) {
                throw $this->invalidCsv();
            }
            $rows = [];
            for ($line = 2; ($record = fgetcsv($stream, escape: '')) !== false; $line++) {
                if ($line > 1000) {
                    throw $this->invalidCsv();
                }
                if ($record === [null]) {
                    continue;
                }
                if (count($rows) >= 100) {
                    throw $this->invalidCsv();
                }
                [$source, $target, $type, $active, $product] = array_pad($record, 5, null);
                $active = $active === null || $active === '' ? null : filter_var($active, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $productId = $product === null || $product === '' ? null
                    : filter_var($product, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $valid = count($record) === count($header) && in_array($type, ['301', '302'], true) && $active !== null
                    && $productId !== false && mb_check_encoding((string) $source, 'UTF-8')
                    && mb_check_encoding((string) $target, 'UTF-8');
                $rows[] = [
                    'line' => $line,
                    'from_path' => mb_scrub((string) $source, 'UTF-8'),
                    'to_path' => mb_scrub((string) $target, 'UTF-8'),
                    'type' => is_numeric($type) ? (int) $type : null,
                    'is_active' => $active,
                    'target_product_id' => $productId ?: null,
                    'error' => $valid ? null : __('seo::app.errors.invalid-redirect-row'),
                ];
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function spreadsheetCell(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) || preg_match('/^[\t\r\n]/', $value) ? "'".$value : $value;
    }

    private function invalidCsv(): SeoValidationException
    {
        return new SeoValidationException(__('seo::app.errors.invalid-redirect-csv'), 'invalid_csv');
    }

    private function tenantId(): int
    {
        return $this->tenants->id() ?? throw new TenantContextMissing(self::class);
    }
}
