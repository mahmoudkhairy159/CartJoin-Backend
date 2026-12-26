<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Models\Admin;
use Modules\Product\App\Contracts\ProductImportRepositoryInterface;
use Modules\Product\App\Contracts\ProductImportServiceInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Imports\ProductImportSheet;
use Modules\Product\App\Jobs\ImportProductsJob;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class ProductImportService implements ProductImportServiceInterface
{
    public function __construct(private readonly ProductImportRepositoryInterface $repository, private readonly ProductReviewServiceInterface $reviews) {}

    public function queue(UploadedFile $file, bool $override = true): array
    {
        $context = ProductReviewContext::authenticated();
        if ($context->type !== ProductReviewActorType::TENANT) {
            throw new AuthorizationException;
        }
        $this->reviews->withImportContext($context, fn () => null);
        app(FeaturePolicyServiceInterface::class)->assertAvailable($context->tenantId, 'tenant.catalog.import');
        $path = $file->store('product-imports', 's3');
        $job = $this->repository->open($context, $path);
        ImportProductsJob::dispatch($job->id, $context->tenantId, $override)->afterCommit();

        return ['success' => true, 'message' => __('product::app.products.import.dispatched'),
            'data' => ['import_id' => (int) $job->id]];
    }

    public function result(int $id): array
    {
        $context = ProductReviewContext::authenticated();
        if ($context->type !== ProductReviewActorType::TENANT) {
            throw new AuthorizationException;
        }

        $result = $this->reviews->withImportContext($context, fn () => $this->repository->result($this->repository->job($id, $context->tenantId)));
        // Queue workers may use a different language from the reader. Translate
        // recognized Product messages at read time without rewriting the journal
        // or interpreting arbitrary spreadsheet text as a translation key.
        $messages = [];
        foreach (['en', 'ar'] as $locale) {
            foreach (Lang::get('product::app.review.errors', [], $locale) as $key => $message) {
                $messages[$message] = __('product::app.review.errors.'.$key);
            }
        }
        foreach ($result['errors'] as &$error) {
            $error['message'] = $messages[$error['message']] ?? $error['message'];
        }
        unset($error);

        return $result;
    }

    public function run(int $id, int $tenantId, bool $override = true): void
    {
        if (app(TenantContextInterface::class)->id() !== $tenantId) {
            throw new AuthorizationException;
        }
        $job = $this->repository->job($id, $tenantId);
        if ($job->status === 'completed') {
            return;
        }
        if ($job->status !== 'queued') {
            throw new AuthorizationException;
        }
        $type = match ($job->actor_type) {
            Admin::class => ProductReviewActorType::PLATFORM,
            TenantAdmin::class => ProductReviewActorType::TENANT,
            default => throw new AuthorizationException,
        };
        $context = new ProductReviewContext($type, (int) $job->actor_id, $tenantId);
        try {
            $this->reviews->withImportContext($context, fn () => null);
            if (! $this->repository->claim($job)) {
                return;
            }
            if ($type === ProductReviewActorType::TENANT) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.catalog.import');
            }
            Excel::import(new ProductImportSheet($tenantId, $override, $context, $job->id), $job->file_path, 's3');
            $this->repository->status($job, 'completed');
        } catch (FeatureUnavailableException) {
            $this->repository->failForFeature($job);
        } catch (\Throwable $error) {
            $this->repository->failed($id, $tenantId);
            throw $error;
        }
        try {
            Storage::disk('s3')->delete($job->file_path);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public function failed(int $id, int $tenantId): void
    {
        $this->repository->failed($id, $tenantId);
    }
}
