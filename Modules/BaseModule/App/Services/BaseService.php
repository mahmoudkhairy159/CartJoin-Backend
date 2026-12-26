<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Services;

use App\Support\ApiPagination;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Throwable;

abstract class BaseService implements BaseServiceInterface
{
    /** @return array{success: false, message: string, error_reference: string} */
    protected function spreadsheetFailure(Throwable $error, string $message): array
    {
        if ($error instanceof ValidationException
            || $error instanceof AuthorizationException
            || $error instanceof HttpResponseException) {
            throw $error;
        }

        $reference = (string) Str::uuid();
        Log::error('Spreadsheet operation failed.', [
            'reference' => $reference,
            'service' => static::class,
            'exception_type' => $error::class,
        ]);

        return ['success' => false, 'message' => $message, 'error_reference' => $reference];
    }

    /**
     * Return the repository used by the default CRUD implementations.
     * Override this in subclasses, or override the individual CRUD methods directly.
     */
    protected function getRepository(): CrudRepositoryInterface
    {
        throw new \BadMethodCallException(
            sprintf('%s must implement getRepository() or override all CRUD methods directly.', static::class)
        );
    }

    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->getRepository()
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function createOne(array $data): Model
    {
        $record = $this->getRepository()->createOne($data);

        if (! $record) {
            throw new \Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $record = $this->getRepository()->getOneById($id, $with, $selected, $withCount);

        if (! $record) {
            // ModelNotFoundException, not a bare Exception: every caller that
            // maps "not found" to a 404 tests for this type (or for the
            // message), and a generic Exception fell through to the 500
            // branch on surfaces like Vendor\BrandController::show().
            throw (new ModelNotFoundException)->setModel(
                $this->getRepository()->model(),
                [$id],
            );
        }

        return $record;
    }

    public function updateOne(array $data, int $id): bool
    {
        $updated = $this->getRepository()->updateOne($data, $id);

        if (! $updated) {
            throw new \Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    public function deleteOne(int $id): bool
    {
        $deleted = $this->getRepository()->deleteOne($id);

        if (! $deleted) {
            throw new \Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }

    public function export(array $filters = [], int $chunkSize = 1000)
    {
        throw new \BadMethodCallException(
            sprintf('%s must implement export().', static::class)
        );
    }

    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        throw new \BadMethodCallException(
            sprintf('%s must implement import().', static::class)
        );
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        throw new \BadMethodCallException(
            sprintf('%s must implement validateImport().', static::class)
        );
    }
}
