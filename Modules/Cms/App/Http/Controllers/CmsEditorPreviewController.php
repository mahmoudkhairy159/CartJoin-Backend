<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Cms\App\Contracts\CmsEditorPreviewInterface;

final class CmsEditorPreviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CmsEditorPreviewInterface $preview) {}

    public function tenant(Request $request): JsonResponse
    {
        return $this->respond($request, false);
    }

    public function admin(Request $request): JsonResponse
    {
        return $this->respond($request, true);
    }

    private function respond(Request $request, bool $central): JsonResponse
    {
        try {
            $query = $request->validate([
                'kind' => ['required', 'string', Rule::in(array_keys(CmsEditorPreviewInterface::PERMISSIONS))],
                'id' => [$central ? 'required' : 'sometimes', 'required', 'integer', 'min:1'],
            ]);
            $kind = $query['kind'];
            $id = isset($query['id']) ? (int) $query['id'] : null;
            $permission = CmsEditorPreviewInterface::PERMISSIONS[$kind];
            $actor = $request->user($central ? 'admin-api' : 'tenant-api');
            $allowed = $actor !== null && match (true) {
                $central => $actor->hasPermission($permission.'.show'),
                $id === null => $actor->hasPermission($permission.'.create'),
                default => $actor->hasPermission($permission.'.update') || $actor->hasPermission($permission.'.show'),
            };
            if (! $allowed) {
                return $this->errorResponse([], __('basemodule::app.unauthorized'), 403);
            }

            $data = $central ? $this->preview->forAdmin($kind, $id) : $this->preview->forTenant($kind, $id);

            return $this->successResponse($data)->header('Cache-Control', 'private, no-store');
        } catch (ModelNotFoundException|TenantNotResolvable) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        }
    }
}
