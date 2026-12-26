<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Product\App\Contracts\ProductReviewRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewAction;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Exceptions\ProductReviewConflict;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductReviewEvent;

final class ProductReviewService implements ProductReviewServiceInterface
{
    private array $editing = [];

    private ?ProductReviewContext $importContext = null;

    private function context(): ProductReviewContext
    {
        return $this->importContext ?? ProductReviewContext::authenticated();
    }

    public function withImportContext(ProductReviewContext $context, Closure $work): mixed
    {
        if ($this->importContext !== null || $context->type === ProductReviewActorType::VENDOR
            || $context->tenantId !== app(TenantContextInterface::class)->id()
            || ! $this->repository->actor($context)->hasPermission('catalog.products.import')) {
            throw new AuthorizationException;
        }
        $this->importContext = $context;
        try {
            return $work();
        } finally {
            $this->importContext = null;
        }
    }

    public function __construct(private readonly ProductReviewRepositoryInterface $repository, private readonly ProductActivationQuota $quota) {}

    public function state(int $productId): array
    {
        $context = $this->context();
        $product = $this->repository->product($context, $productId);
        $actor = $this->repository->actor($context);
        if (! $actor->hasPermission($context->type === ProductReviewActorType::VENDOR ? 'vendor.products.show' : 'catalog.products.show')) {
            throw new AuthorizationException;
        }

        return $this->describe($context, $product);
    }

    public function events(int $productId, ?int $beforeId = null): array
    {
        $context = $this->context();
        $product = $this->repository->product($context, $productId);
        $actor = $this->repository->actor($context);
        if (! $actor->hasPermission($context->type === ProductReviewActorType::VENDOR ? 'vendor.products.show' : 'catalog.products.show')) {
            throw new AuthorizationException;
        }
        $events = $this->repository->events($product, $beforeId, 100, $context->vendorId);

        return ['items' => $events->map(fn ($event) => $this->event($context, $event))->all(),
            'next_before_id' => $events->count() === 100 ? (int) $events->last()->id : null];
    }

    public function submit(int $productId, array $command): array
    {
        return $this->command($productId, ProductReviewAction::SUBMITTED, $command);
    }

    public function approve(int $productId, array $command): array
    {
        return $this->command($productId, ProductReviewAction::APPROVED, $command);
    }

    public function reject(int $productId, array $command): array
    {
        return $this->command($productId, ProductReviewAction::REJECTED, $command);
    }

    public function unpublish(int $productId): array
    {
        $context = $this->context();

        return DB::transaction(function () use ($context, $productId): array {
            $product = $this->repository->product($context, $productId);
            $this->repository->lockOwner((int) $product->tenant_id);
            $product = $this->repository->product($context, $productId, true);
            $actor = $this->repository->actor($context);
            if ($context->type === ProductReviewActorType::VENDOR || ! $actor->hasPermission('catalog.products.publish')) {
                throw new AuthorizationException;
            }
            if ($product->status === ProductStatus::INACTIVE) {
                return $this->describe($context, $product);
            }
            $before = $product->status;
            $product = $this->repository->save($product, ['status' => ProductStatus::INACTIVE, 'review_revision' => (int) $product->review_revision + 1]);
            $this->append($context, $product, ProductReviewAction::INVALIDATED, $before, $this->repository->snapshot($product), __('product::app.review.unpublished'), (string) Str::uuid(), hash('sha256', 'unpublished:'.$product->review_revision));

            return $this->describe($context, $product);
        }, 3);
    }

    private function command(int $productId, ProductReviewAction $action, array $input): array
    {
        $context = $this->context();
        $data = $this->validated($input);

        return DB::transaction(function () use ($context, $productId, $action, $data): array {
            // Match publication's tenant→product lock order so mode/policy changes serialize with reviews.
            $product = $this->repository->product($context, $productId);
            $this->repository->lockOwner((int) $product->tenant_id);
            $product = $this->repository->product($context, $productId, true);
            $actor = $this->repository->actor($context);
            $permission = $action === ProductReviewAction::SUBMITTED ? 'vendor.products.submit' : 'catalog.products.publish';
            if (($action === ProductReviewAction::SUBMITTED) !== ($context->type === ProductReviewActorType::VENDOR) || ! $actor->hasPermission($permission)) {
                throw new AuthorizationException;
            }
            $hash = hash('sha256', json_encode([$action->value, $context->type->value, $context->actorId, $data['expected_revision'], $data['content_fingerprint'], $data['message']], JSON_THROW_ON_ERROR));
            $replay = $this->repository->eventByRequest($product, $data['idempotency_key']);
            if ($replay) {
                if (! hash_equals($replay->payload_hash, $hash)) {
                    throw new ProductReviewConflict(__('product::app.review.errors.receipt_conflict'));
                }

                return [...$this->describe($context, $product), 'receipt' => $this->event($context, $replay), 'replayed' => true];
            }
            $snapshot = $this->repository->snapshot($product);
            $fingerprint = $this->fingerprint($snapshot);
            if ((int) $product->review_revision !== $data['expected_revision'] || ! hash_equals($fingerprint, $data['content_fingerprint'])) {
                throw new ProductReviewConflict(__('product::app.review.errors.changed'));
            }
            $before = $product->status;
            if ($action === ProductReviewAction::SUBMITTED) {
                if ($product->vendor_id === null || $before === ProductStatus::ACTIVE) {
                    throw ValidationException::withMessages(['status' => __('product::app.review.errors.submit_state')]);
                }
                $latest = $this->repository->latest($product, null, $context->vendorId);
                if ($before === ProductStatus::UNDER_REVIEW && $latest?->action === ProductReviewAction::SUBMITTED && hash_equals($latest->content_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['status' => __('product::app.review.errors.already_submitted')]);
                }
                $to = ProductStatus::UNDER_REVIEW;
            } elseif ($action === ProductReviewAction::APPROVED) {
                if ($before === ProductStatus::ACTIVE) {
                    throw ValidationException::withMessages(['status' => __('product::app.review.errors.already_published')]);
                }
                $submission = $this->repository->latest($product, [ProductReviewAction::SUBMITTED->value]);
                if ($before === ProductStatus::UNDER_REVIEW && $submission && ! hash_equals($submission->content_fingerprint, $fingerprint)) {
                    throw new ProductReviewConflict(__('product::app.review.errors.changed'));
                }
                $to = ProductStatus::ACTIVE;
                $candidate = clone $product;
                $candidate->forceFill(['status' => $to, 'published_at' => now()]);
                $this->quota->ensureCapacity($candidate);
            } else {
                if ($before !== ProductStatus::UNDER_REVIEW) {
                    throw ValidationException::withMessages(['status' => __('product::app.review.errors.reject_state')]);
                }
                $to = ProductStatus::DRAFT;
            }
            $revision = (int) $product->review_revision + 1;
            $product = $this->repository->save($product, ['status' => $to, 'review_revision' => $revision,
                ...($action === ProductReviewAction::APPROVED ? ['published_at' => now()] : [])]);
            $event = $this->append($context, $product, $action, $before, $snapshot, $data['message'], $data['idempotency_key'], $hash);

            return [...$this->describe($context, $product), 'receipt' => $this->event($context, $this->repository->latest($product) ?? $event), 'replayed' => false];
        }, 3);
    }

    public function edit(int $productId, Closure $write, Closure|bool $material = true): mixed
    {
        $context = $this->context();
        if (isset($this->editing[$productId])) {
            return $write($this->repository->product($context, $productId, true));
        }

        return DB::transaction(function () use ($context, $productId, $write, $material): mixed {
            $product = $this->repository->product($context, $productId);
            $this->repository->lockOwner((int) $product->tenant_id);
            $product = $this->repository->product($context, $productId, true);
            $actor = $this->repository->actor($context);
            $material = $material instanceof Closure ? (bool) $material($product) : $material;
            if ($material && $product->status === ProductStatus::ACTIVE && $context->type !== ProductReviewActorType::VENDOR && ! $actor->hasPermission('catalog.products.publish')) {
                throw new AuthorizationException;
            }
            $beforeStatus = $product->status;
            $beforePublication = $product->getRawOriginal('published_at');
            $before = $material ? $this->fingerprint($this->repository->snapshot($product)) : null;
            $this->editing[$productId] = true;
            try {
                $result = $write($product);
            } finally {
                unset($this->editing[$productId]);
            }
            if (! $material) {
                return $result;
            }
            $product = $this->repository->product($context, $productId, true);
            $snapshot = $this->repository->snapshot($product);
            if (hash_equals($before, $this->fingerprint($snapshot)) && $beforeStatus === $product->status && $beforePublication === $product->getRawOriginal('published_at')) {
                return $result;
            }
            // Full edit forms often include unchanged catalog fields. Check the
            // actual stored change, rolling back unauthorized live-content edits.
            if ($beforeStatus === ProductStatus::ACTIVE && $context->type !== ProductReviewActorType::VENDOR && ! $actor->hasPermission('catalog.products.publish')) {
                throw new AuthorizationException;
            }
            $hasHistory = $this->repository->hasHistory($product);
            $reviewRequired = $product->vendor_id !== null && ($context->type === ProductReviewActorType::VENDOR || $beforeStatus === ProductStatus::UNDER_REVIEW);
            $changes = ['review_revision' => (int) $product->review_revision + 1];
            if ($reviewRequired && in_array($beforeStatus, [ProductStatus::ACTIVE, ProductStatus::UNDER_REVIEW], true)) {
                $changes['status'] = ProductStatus::DRAFT;
            }
            $product = $this->repository->save($product, $changes);
            if ($hasHistory || $beforeStatus === ProductStatus::ACTIVE || $beforeStatus === ProductStatus::UNDER_REVIEW) {
                $action = $product->status === ProductStatus::ACTIVE ? ProductReviewAction::APPROVED : ProductReviewAction::INVALIDATED;
                $message = __('product::app.review.'.($action === ProductReviewAction::APPROVED ? 'published_content_updated' : 'content_changed'));
                $this->append($context, $product, $action, $beforeStatus, $snapshot, $message, (string) Str::uuid(), hash('sha256', $before.$this->fingerprint($snapshot)));
            }

            return $result;
        }, 3);
    }

    public function authorizeVisibility(Product $candidate): void
    {
        if ($candidate->vendor_id !== null && $candidate->status === ProductStatus::UNDER_REVIEW && (! $candidate->exists || $candidate->isDirty('status'))) {
            throw ValidationException::withMessages(['status' => __('product::app.review.errors.use_review_action')]);
        }
        $before = $candidate->exists && (int) $candidate->getRawOriginal('status') === ProductStatus::ACTIVE->value;
        $after = $candidate->status === ProductStatus::ACTIVE;
        $changed = (! $candidate->exists && $after) || (($before || $after) && $candidate->isDirty(['status', 'published_at', 'tenant_id', 'vendor_id']));
        if (! $changed) {
            return;
        }
        $context = $this->context();
        $actor = $this->repository->actor($context);
        if ($context->type === ProductReviewActorType::VENDOR || ! $actor->hasPermission('catalog.products.publish')) {
            throw new AuthorizationException;
        }
        if ($candidate->vendor_id !== null) {
            throw ValidationException::withMessages(['status' => __('product::app.review.errors.use_review_action')]);
        }
    }

    public function archiveOrDelete(int $productId, Closure $delete): bool
    {
        $context = $this->context();

        return DB::transaction(function () use ($context, $productId, $delete): bool {
            $product = $this->repository->product($context, $productId);
            $this->repository->lockOwner((int) $product->tenant_id);
            $product = $this->repository->product($context, $productId, true);
            $actor = $this->repository->actor($context);
            if ($product->status === ProductStatus::ACTIVE && $context->type !== ProductReviewActorType::VENDOR && ! $actor->hasPermission('catalog.products.publish')) {
                throw new AuthorizationException;
            }
            if (! $this->repository->hasHistory($product)) {
                return (bool) $delete();
            }
            if ($product->status === ProductStatus::ARCHIVED) {
                return true;
            }
            $before = $product->status;
            $product = $this->repository->save($product, ['status' => ProductStatus::ARCHIVED, 'review_revision' => (int) $product->review_revision + 1]);
            $this->append($context, $product, ProductReviewAction::INVALIDATED, $before, $this->repository->snapshot($product), __('product::app.review.archived'), (string) Str::uuid(), hash('sha256', 'archived:'.$product->review_revision));

            return true;
        }, 3);
    }

    private function describe(ProductReviewContext $context, Product $product): array
    {
        $snapshot = $this->repository->snapshot($product);
        $events = $this->repository->events($product, null, 100, $context->vendorId);
        $actor = $this->repository->actor($context);
        $vendor = $context->type === ProductReviewActorType::VENDOR;
        $publisher = ! $vendor && $actor->hasPermission('catalog.products.publish');
        $latest = $this->repository->latest($product, null, $context->vendorId);
        $submission = $this->repository->latest($product, [ProductReviewAction::SUBMITTED->value], $context->vendorId);
        $publicationErrors = [];
        if ($product->status !== ProductStatus::ACTIVE) {
            $candidate = clone $product;
            $candidate->forceFill(['status' => ProductStatus::ACTIVE, 'published_at' => now()]);
            try {
                $this->quota->ensureCapacity($candidate);
            } catch (ValidationException $error) {
                $publicationErrors = $error->errors();
            }
        }

        return ['product_id' => (int) $product->id, 'tenant_id' => (int) $product->tenant_id, 'vendor_id' => $product->vendor_id === null ? null : (int) $product->vendor_id,
            'status' => $product->status->value, 'revision' => (int) ($product->review_revision ?? 1), 'content_fingerprint' => $this->fingerprint($snapshot), 'current_content' => $snapshot,
            'submitted_content' => $submission?->snapshot, 'latest_event' => $latest ? $this->event($context, $latest) : null,
            'publication_errors' => $publicationErrors,
            'can_submit' => $vendor && $actor->hasPermission('vendor.products.submit') && $product->vendor_id !== null && $product->status !== ProductStatus::ACTIVE
                && ! ($product->status === ProductStatus::UNDER_REVIEW && $latest?->action === ProductReviewAction::SUBMITTED && hash_equals($latest->content_fingerprint, $this->fingerprint($snapshot))),
            'can_approve' => $publisher && $product->status !== ProductStatus::ACTIVE,
            'can_reject' => $publisher && $product->status === ProductStatus::UNDER_REVIEW,
            'events' => $events->reverse()->values()->map(fn ($event) => $this->event($context, $event))->all(),
            'history_before_id' => $events->count() === 100 ? (int) $events->last()->id : null];
    }

    private function append(ProductReviewContext $context, Product $product, ProductReviewAction $action, ProductStatus $before, array $snapshot, string $message, string $key, string $hash): ProductReviewEvent
    {
        return $this->repository->append(['tenant_id' => $product->tenant_id, 'product_id' => $product->id, 'vendor_id' => $product->vendor_id,
            'action' => $action->value, 'actor_type' => $context->type->value, 'actor_id' => $context->actorId,
            'from_status' => $before->value, 'to_status' => $product->status->value, 'result_revision' => $product->review_revision,
            'idempotency_key' => strtolower($key), 'payload_hash' => $hash, 'content_fingerprint' => $this->fingerprint($snapshot),
            'snapshot' => $snapshot, 'message' => $message, 'occurred_at' => now()]);
    }

    private function event(ProductReviewContext $context, ProductReviewEvent $event): array
    {
        return ['id' => (int) $event->id, 'action' => $event->action->value, 'actor_type' => $event->actor_type->value,
            ...($context->type !== ProductReviewActorType::VENDOR ? ['actor_id' => $event->actor_name === null ? null : $event->actor_id, 'actor_name' => $event->actor_name] : []),
            'from_status' => (int) $event->from_status, 'to_status' => (int) $event->to_status, 'result_revision' => (int) $event->result_revision,
            'message' => $event->message, 'content_fingerprint' => $event->content_fingerprint, 'snapshot' => $event->snapshot, 'occurred_at' => $event->occurred_at->toIso8601String()];
    }

    private function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function validated(array $input): array
    {
        foreach (array_diff(array_keys($input), ['idempotency_key', 'expected_revision', 'content_fingerprint', 'message']) as $field) {
            throw ValidationException::withMessages([$field => __('product::app.review.errors.scope')]);
        }
        $key = strtolower((string) ($input['idempotency_key'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));
        $revision = filter_var($input['expected_revision'] ?? null, FILTER_VALIDATE_INT);
        $fingerprint = (string) ($input['content_fingerprint'] ?? '');
        $errors = [];
        if (! Str::isUuid($key)) {
            $errors['idempotency_key'] = __('product::app.review.errors.request_key');
        }
        if ($revision === false || $revision < 1) {
            $errors['expected_revision'] = __('product::app.review.errors.revision');
        }
        if (! preg_match('/^[a-f0-9]{64}$/D', $fingerprint)) {
            $errors['content_fingerprint'] = __('product::app.review.errors.fingerprint');
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 4000) {
            $errors['message'] = __('product::app.review.errors.message');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['idempotency_key' => $key, 'expected_revision' => $revision, 'content_fingerprint' => $fingerprint, 'message' => $message];
    }
}
