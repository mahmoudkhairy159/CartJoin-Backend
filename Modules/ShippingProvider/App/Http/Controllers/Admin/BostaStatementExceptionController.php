<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\ShippingProvider\App\Contracts\BostaStatementServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Admin\BostaStatementExceptionRequest;
use Modules\ShippingProvider\App\Http\Resources\BostaStatementExceptionResource;

final class BostaStatementExceptionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly BostaStatementServiceInterface $statements) {}

    public function index(BostaStatementExceptionRequest $request): JsonResponse
    {
        $page = $this->statements->paginateAttention(
            (int) $request->validated('tenant_id'),
            (int) $request->validated('per_page', 15),
            (int) $request->validated('page', 1),
        );

        return $this->successResponse([
            'items' => BostaStatementExceptionResource::collection($page->items()),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
