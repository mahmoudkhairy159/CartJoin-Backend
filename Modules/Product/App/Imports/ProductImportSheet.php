<?php

declare(strict_types=1);

namespace Modules\Product\App\Imports;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Repositories\ProductImportRepository;
use Modules\Product\App\Repositories\ProductReviewRepository;
use Modules\Product\App\Services\ProductActivationQuota;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;

/**
 * Reads the imported spreadsheet and upserts products per row.
 * Duplicate-SKU rows REPLACE the existing product record (spec edge case).
 */
class ProductImportSheet implements ToCollection, WithChunkReading, WithHeadingRow
{
    private int $rowNumber = 1;

    public array $rowErrors = [];

    public function __construct(
        protected int $tenantId,
        protected bool $override = true,
        protected ?ProductReviewContext $context = null,
        protected ?int $importId = null,
    ) {}

    public function chunkSize(): int
    {
        return 500;
    }

    public function collection(Collection $rows): void
    {
        $repository = app(ProductImportRepository::class);
        $reviews = app(ProductReviewServiceInterface::class);
        $featurePolicies = app(FeaturePolicyServiceInterface::class);
        $productsAdded = false;
        foreach ($rows as $row) {
            $this->rowNumber++;
            $errors = [];
            try {
                $context = $this->context ?? ProductReviewContext::authenticated();
                if ($context->tenantId !== $this->tenantId) {
                    throw new AuthorizationException;
                }
                $process = function () use ($row, $repository, $reviews, $context, $featurePolicies) {
                    if ($context->type === ProductReviewActorType::TENANT) {
                        $featurePolicies->assertAvailable($this->tenantId, 'tenant.catalog.import');
                    }
                    $sku = trim((string) $row->get('sku'));
                    if ($sku === '') {
                        throw ValidationException::withMessages(['sku' => __('product::app.review.errors.import_sku')]);
                    }
                    $existing = $repository->product($this->tenantId, $sku);
                    if ($existing && ! $this->override) {
                        return [[], false];
                    }
                    $requested = $this->enumValue(ProductStatus::class, $row->get('status'), $existing?->status ?? ProductStatus::DRAFT);
                    if (! in_array($row->get('is_featured'), [null, '', 0, 1, '0', '1', false, true], true)) {
                        throw ValidationException::withMessages(['is_featured' => __('product::app.review.errors.import_boolean')]);
                    }
                    $featured = $row->get('is_featured');
                    if ($featured === null || $featured === '') {
                        $featured = $existing?->is_featured ?? 0;
                    }
                    $payload = [
                        'tenant_id' => $this->tenantId,
                        'sku' => $sku,
                        'type' => $this->enumValue(ProductType::class, $row->get('type'), $existing?->type ?? ProductType::SIMPLE),
                        'status' => $requested,
                        'is_featured' => (int) $featured,
                        'published_at' => $existing?->published_at,
                    ];
                    $held = false;
                    if (($requested === ProductStatus::UNDER_REVIEW->value && $existing?->status !== ProductStatus::UNDER_REVIEW)
                        || ($existing?->vendor_id !== null && $requested === ProductStatus::ACTIVE->value && $existing->status !== ProductStatus::ACTIVE)) {
                        $payload['status'] = ProductStatus::DRAFT->value;
                        $held = true;
                    }
                    $write = function (?Product $product = null) use ($payload, $repository, $reviews): Product {
                        $candidate = $product ? (clone $product)->fill($payload) : new Product($payload);
                        $reviews->authorizeVisibility($candidate);
                        app(ProductActivationQuota::class)->ensureCapacity($candidate, $product !== null && $candidate->status === ProductStatus::ACTIVE && $candidate->isDirty('type'));

                        return $repository->write($product, $payload);
                    };
                    if ($existing) {
                        $reviews->edit($existing->id, $write, fn (Product $product): bool => $product->type->value !== $payload['type'] || $product->status->value !== $payload['status']);
                    } else {
                        $write();
                    }

                    return [$held ? ['status' => [__('product::app.review.errors.import_held')]] : [], $existing === null];
                };
                [$errors, $created] = DB::transaction(function () use ($reviews, $context, $process) {
                    app(ProductReviewRepository::class)->lockOwner($this->tenantId);

                    return $reviews->withImportContext($context, $process);
                });
                $productsAdded = $productsAdded || $created;
            } catch (FeatureUnavailableException $error) {
                throw $error;
            } catch (ValidationException $error) {
                $errors = $error->errors();
            } catch (AuthorizationException) {
                $errors = ['permission' => [__('product::app.review.errors.import_permission')]];
            } catch (\Throwable $error) {
                report($error);
                $errors = ['row' => [__('product::app.review.errors.import_failed')]];
            }
            if ($errors !== [] && count($this->rowErrors) < 100) {
                $this->rowErrors[$this->rowNumber] = $errors;
            }
            if ($this->importId !== null) {
                $repository->row($repository->job($this->importId, $this->tenantId), $this->rowNumber, $errors);
            }
        }

        if ($productsAdded && app()->bound(BillingNoticeServiceInterface::class)) {
            app(BillingNoticeServiceInterface::class)->queueQuotaWarnings($this->tenantId, 'products');
        }
    }

    /**
     * Coerce an imported enum value (int/string label) to the backing value.
     */
    protected function enumValue(string $enumClass, mixed $value, $default): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        $field = $enumClass === ProductType::class ? 'type' : 'status';
        if ($value === null || $value === '') {
            return $default->value;
        }

        if (is_numeric($value)) {
            if (! preg_match('/^[0-9]+$/D', (string) $value)) {
                throw ValidationException::withMessages([$field => __('product::app.review.errors.import_enum')]);
            }
            $case = $enumClass::tryFrom((int) $value);

            if ($case) {
                return $case->value;
            }
            throw ValidationException::withMessages([$field => __('product::app.review.errors.import_enum')]);
        }

        foreach ($enumClass::cases() as $case) {
            if (strcasecmp($case->name, (string) $value) === 0) {
                return $case->value;
            }
        }

        throw ValidationException::withMessages([$field => __('product::app.review.errors.import_enum')]);
    }
}
