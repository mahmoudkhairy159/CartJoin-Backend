<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Enums\ImportJobStatus;
use Modules\Core\App\Models\ImportJob;
use Modules\Core\App\Models\ImportRowError;
use Modules\Product\App\Contracts\ProductImportRepositoryInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Models\Product;
use Modules\TenantAdmin\App\Models\TenantAdmin;

/** Adapter to Core's shared import journal; no staged file path is exposed. */
final class ProductImportRepository extends CustomBaseRepository implements ProductImportRepositoryInterface
{
    public function model(): string
    {
        return ImportJob::class;
    }

    public function open(ProductReviewContext $context, string $path): ImportJob
    {
        return ImportJob::create(['tenant_id' => $context->tenantId, 'actor_id' => $context->actorId,
            'actor_type' => $context->type === ProductReviewActorType::PLATFORM ? Admin::class : TenantAdmin::class,
            'module' => 'Product', 'file_path' => $path, 'status' => 'queued']);
    }

    public function job(int $id, int $tenantId): ImportJob
    {
        return ImportJob::query()->where('tenant_id', $tenantId)->where('module', 'Product')->findOrFail($id);
    }

    public function status(ImportJob $job, string $status): void
    {
        $job->update(['status' => $status]);
    }

    public function claim(ImportJob $job): bool
    {
        return ImportJob::query()->where('tenant_id', $job->tenant_id)->whereKey($job->id)->where('status', ImportJobStatus::QUEUED->value)->update(['status' => ImportJobStatus::PROCESSING->value]) === 1;
    }

    public function failed(int $id, int $tenantId): void
    {
        // Queue failure hooks run after middleware unwinds. Use the captured
        // store explicitly; never depend on a previous worker's ambient scope.
        DB::table('import_jobs')->where('tenant_id', $tenantId)->where('module', 'Product')->where('id', $id)
            ->whereIn('status', [ImportJobStatus::QUEUED->value, ImportJobStatus::PROCESSING->value])->update(['status' => ImportJobStatus::FAILED->value, 'updated_at' => now()]);
    }

    public function failForFeature(ImportJob $job): void
    {
        DB::transaction(function () use ($job): void {
            $current = ImportJob::query()->where('tenant_id', $job->tenant_id)->where('module', 'Product')
                ->whereKey($job->id)->where('status', ImportJobStatus::PROCESSING->value)->lockForUpdate()->first();
            if ($current === null) {
                return;
            }

            $current->update(['status' => 'failed', 'error_count' => $current->error_count + 1]);
            ImportRowError::create([
                'tenant_id' => $current->tenant_id,
                'import_job_id' => $current->id,
                'row_number' => $current->processed_rows + 2,
                'field' => 'feature',
                'message' => __('product::app.review.errors.import_feature_unavailable'),
            ]);
        });
    }

    public function row(ImportJob $job, int $number, array $errors): void
    {
        $job->increment('total_rows');
        $job->increment('processed_rows');
        if ($errors !== []) {
            $job->increment('error_count');
            foreach ($errors as $field => $messages) {
                foreach ((array) $messages as $message) {
                    ImportRowError::create(['tenant_id' => $job->tenant_id, 'import_job_id' => $job->id,
                        'row_number' => $number, 'field' => $field, 'message' => $message]);
                }
            }
        }
    }

    public function result(ImportJob $job): array
    {
        $job->refresh();

        return ['id' => (int) $job->id, 'status' => $job->status, 'total_rows' => (int) $job->total_rows,
            'processed_rows' => (int) $job->processed_rows, 'error_count' => (int) $job->error_count,
            'errors' => ImportRowError::query()->where('tenant_id', $job->tenant_id)->where('import_job_id', $job->id)
                ->orderBy('row_number')->orderBy('id')->limit(100)->get(['row_number', 'field', 'message'])->toArray(),
            'error_details_limited_to' => 100];
    }

    public function product(int $tenantId, ?string $sku): ?Product
    {
        return $sku ? Product::query()->where('tenant_id', $tenantId)->where('sku', $sku)->lockForUpdate()->first() : null;
    }

    public function write(?Product $product, array $data): Product
    {
        if ($product === null) {
            $product = new Product;
            $product->deferQuotaWarning = true;
        }
        $product->fill($data)->save();

        return $product;
    }
}
