<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use App\Exceptions\Tenancy\TenantNotResolvable;
use App\Services\Tenancy\TenantHostSelector;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectRepositoryInterface;
use Modules\Seo\App\Contracts\SeoRedirectServiceInterface;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Seo\App\Support\StorefrontSeoUrls;

final readonly class SeoRedirectService implements SeoRedirectServiceInterface
{
    private const MAX_HOPS = 32;

    public function __construct(
        private SeoRedirectRepositoryInterface $repository,
        private TenantHostSelector $hosts,
        private StorefrontSeoUrls $storefront,
        private ProductRepositoryInterface $products,
    ) {}

    public function create(array $data, int $tenantId): SeoRedirect
    {
        return $this->write($tenantId, function () use ($data, $tenantId): SeoRedirect {
            $rules = $this->repository->rules($tenantId);
            $attributes = $this->attributes($data, $tenantId);
            $this->assertAvailable($rules, $attributes['from_path_key']);
            $redirect = $this->repository->create(['tenant_id' => $tenantId] + $attributes);
            $rules->push($redirect);
            $this->recalculate($tenantId, $rules, [$redirect]);

            return $redirect;
        });
    }

    public function update(SeoRedirect $stored, array $data): SeoRedirect
    {
        $tenantId = (int) $stored->tenant_id;

        return $this->write($tenantId, function () use ($stored, $data, $tenantId): SeoRedirect {
            $rules = $this->repository->rules($tenantId);
            $redirect = $rules->find($stored->getKey());
            abort_if($redirect === null, 404);

            $attributes = $this->attributes($data, $tenantId, $redirect);
            if (array_key_exists('from_path', $data)) {
                $this->assertAvailable($rules, $attributes['from_path_key'], $redirect);
            }
            $this->repository->persistRule($redirect->fill($attributes));
            $this->recalculate($tenantId, $rules, [$redirect]);

            return $redirect;
        });
    }

    public function bulk(int $tenantId, array $ids, string $action): int
    {
        return $this->write($tenantId, function () use ($tenantId, $ids, $action): int {
            $rules = $this->repository->rules($tenantId);
            $selected = $rules->whereIn('id', $ids);
            abort_unless($selected->count() === count(array_unique($ids)), 404);

            foreach ($selected as $redirect) {
                if ($action === 'delete') {
                    $this->repository->removeRule($redirect);
                } else {
                    $this->repository->persistRule($redirect->fill(['is_active' => 0]));
                }
            }

            $this->recalculate($tenantId, $action === 'delete' ? $rules->whereNotIn('id', $ids) : $rules);

            return $selected->count();
        });
    }

    public function resolve(int $tenantId, string $url, ?callable $isLive = null): ?SeoRedirect
    {
        $path = RedirectUrl::relative($url);
        if ($path === null || RedirectUrl::reserved($path) || ($isLive !== null && $isLive($path))) {
            return null;
        }

        $find = fn (string $current): ?SeoRedirect => RedirectUrl::reserved($current) || ($isLive !== null && $isLive($current))
            ? null : $this->repository->findActiveByPath($tenantId, $current);
        $redirect = $this->repository->findActiveByPath($tenantId, $path);
        if ($redirect === null) {
            return null;
        }

        $to = $this->walk($tenantId, $redirect, $find, runtime: true, locale: RedirectUrl::locale($path));
        if ($to === null) {
            return null;
        }

        return $redirect->fill(['to_path' => $to]);
    }

    /** Validate a batch against the same graph used by single-rule writes. */
    public function import(int $tenantId, array $rows, bool $dryRun): array
    {
        $process = function () use ($tenantId, $rows, $dryRun): array {
            $rules = $this->repository->rules($tenantId);
            $prepared = [];
            foreach ($rows as $index => $row) {
                if ($row['error'] !== null) {
                    continue;
                }
                try {
                    $attributes = $this->attributes($row, $tenantId);
                    $this->assertAvailable($rules, $attributes['from_path_key']);
                    if ($rules->contains(fn (SeoRedirect $other): bool => mb_strtolower($other->from_path) === mb_strtolower($attributes['from_path']))) {
                        throw $this->duplicate();
                    }
                    $prepared[$index] = new SeoRedirect(['tenant_id' => $tenantId] + $attributes);
                    $rules->push($prepared[$index]);
                } catch (SeoValidationException $error) {
                    $rows[$index]['error'] = $error->getMessage();
                }
            }
            $find = $this->graphLookup($rules);
            foreach ($prepared as $index => $rule) {
                if ($rule->is_active && $this->walk($tenantId, $rule, $find) === null) {
                    $rows[$index]['error'] = $this->loop()->getMessage();
                }
            }
            if ($dryRun || array_filter(array_column($rows, 'error')) !== []) {
                return ['rows' => $rows, 'imported' => 0];
            }

            foreach ($prepared as $rule) {
                $this->repository->persistRule($rule);
            }
            $this->recalculate($tenantId, $rules);
            if ($prepared !== []) {
                GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();
            }

            return ['rows' => $rows, 'imported' => count($prepared)];
        };

        return $dryRun ? $process() : $this->write($tenantId, $process, regenerate: false);
    }

    /** @return iterable<SeoRedirect> */
    public function export(int $tenantId): iterable
    {
        return $this->repository->exportForTenant($tenantId);
    }

    /** @param iterable<SeoRedirect> $rules @param list<SeoRedirect> $changed */
    private function recalculate(int $tenantId, iterable $rules, array $changed = []): void
    {
        $find = $this->graphLookup($rules);

        foreach ($rules as $rule) {
            if (! $rule->is_active) {
                continue;
            }
            $to = $this->walk($tenantId, $rule, $find);
            if ($to === null) {
                if (in_array($rule, $changed, true)) {
                    throw $this->loop();
                }

                continue;
            }
            if ($rule->to_path !== $to && strlen($to) <= RedirectUrl::MAX_LENGTH) {
                $this->repository->persistRule($rule->fill(['to_path' => $to]));
            }
        }
    }

    /** @param iterable<SeoRedirect> $rules */
    private function graphLookup(iterable $rules): callable
    {
        $graph = [];
        foreach ($rules as $rule) {
            $source = RedirectUrl::relative($rule->from_path);
            if ($rule->is_active && $source !== null && ! RedirectUrl::reserved($source)) {
                $graph[RedirectUrl::keys($source)[0]] ??= $rule;
            }
        }

        return static function (string $current) use ($graph): ?SeoRedirect {
            foreach (RedirectUrl::keys($current) as $key) {
                if (isset($graph[$key])) {
                    return $graph[$key];
                }
            }

            return null;
        };
    }

    private function walk(int $tenantId, SeoRedirect $first, callable $find, bool $runtime = false, ?string $locale = null): ?string
    {
        $redirect = $first;
        $seen = [];
        $effective = null;
        $temporaryBoundary = false;

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $source = RedirectUrl::relative($redirect->from_path);
            if ($source === null || isset($seen[$source])) {
                return null;
            }
            $seen[$source] = true;
            $authored = $redirect->authored_to_path ?? $redirect->to_path;
            if ($redirect->target_product_id !== null) {
                $preferred = RedirectUrl::locale($redirect->authored_to_path ?? '') ?? $locale ?? app()->getLocale();
                $target = $this->productTarget($tenantId, $redirect->target_product_id, $preferred, $runtime);
                if ($target === null) {
                    return $runtime ? null : ($effective ?? $redirect->to_path);
                }

                return $temporaryBoundary ? $effective : $target;
            }
            $to = $this->destination($tenantId, $authored, legacy: $redirect->from_path_key === null);
            if ($to === null) {
                return null;
            }
            if (! $temporaryBoundary) {
                $effective = $to;
            }
            $next = str_starts_with($to, '/') ? $find($to) : null;
            if ($next === null) {
                return $effective;
            }

            // A temporary intermediate rule may change later. Preserve that hop
            // rather than binding the source to its destination permanently.
            $temporaryBoundary = $temporaryBoundary || $next->type === SeoRedirectType::FOUND;
            $redirect = $next;
        }

        return null;
    }

    private function attributes(array $data, int $tenantId, ?SeoRedirect $current = null): array
    {
        if ($current !== null && array_keys($data) === ['is_active'] && ! $data['is_active']) {
            return ['is_active' => 0];
        }

        $from = trim((string) ($data['from_path'] ?? $current?->from_path));
        $productId = array_key_exists('target_product_id', $data) ? $data['target_product_id'] : $current?->target_product_id;
        $productId = $productId === null ? null : (int) $productId;
        $authored = array_key_exists('to_path', $data)
            ? trim((string) $data['to_path'])
            : trim((string) ($current?->authored_to_path ?? ($current?->target_product_id === null ? $current?->to_path : null)));
        $source = RedirectUrl::relative($from);
        $destination = $authored === '' ? null : $this->destination($tenantId, $authored);

        if ($source === null || RedirectUrl::reserved($source) || mb_strlen($from) > RedirectUrl::MAX_LENGTH) {
            throw new SeoValidationException(__('seo::app.errors.invalid-redirect-source'), 'invalid_source');
        }
        if (($destination === null && ($productId === null || $authored !== ''))
            || strlen((string) $destination) > RedirectUrl::MAX_LENGTH || mb_strlen($authored) > RedirectUrl::MAX_LENGTH) {
            throw new SeoValidationException(__('seo::app.errors.invalid-redirect-target'), 'invalid_destination');
        }
        if ($productId !== null && $productId !== $current?->target_product_id
            && ! $this->products->existsForRedirectTarget($tenantId, $productId)) {
            throw new SeoValidationException(__('seo::app.errors.invalid-redirect-product'), 'invalid_destination');
        }
        $key = RedirectUrl::keys($source)[0];
        if ($productId === null && str_starts_with((string) $destination, '/') && in_array($key, RedirectUrl::keys($destination), true)) {
            throw $this->loop();
        }
        $type = $data['type'] ?? $current?->type ?? SeoRedirectType::MOVED_PERMANENTLY;

        return [
            'from_path' => $from,
            'from_path_key' => $key,
            'authored_to_path' => $authored === '' ? null : $authored,
            'target_product_id' => $productId,
            'to_path' => $destination ?? '',
            'type' => $type instanceof SeoRedirectType ? $type : SeoRedirectType::from((int) $type),
            'is_active' => (bool) ($data['is_active'] ?? $current?->is_active ?? true) ? 1 : 0,
        ];
    }

    private function productTarget(int $tenantId, int $id, string $locale, bool $runtime): ?string
    {
        $product = $this->products->findRedirectTarget($tenantId, $id, published: $runtime);
        if ($product === null) {
            return null;
        }

        $paths = StorefrontSeoUrls::productPaths($product);

        return $paths[$locale] ?? ($paths[array_key_first($paths)] ?? null);
    }

    private function destination(int $tenantId, string $value, bool $legacy = false): ?string
    {
        if (str_starts_with($value, '/')) {
            return RedirectUrl::relative($value, allowFragment: true);
        }
        if (! preg_match('~^https?://~i', $value)) {
            return $legacy && ! str_contains($value, ':') ? RedirectUrl::relative('/'.$value, allowFragment: true) : null;
        }
        $parts = parse_url($value);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || ! isset($parts['host'])) {
            return null;
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && ! filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return null;
        }
        $relative = RedirectUrl::relative(($parts['path'] ?? '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''), allowFragment: true);
        if ($relative === null) {
            return null;
        }

        $origin = strtolower($parts['scheme']).'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        try {
            if ($this->hosts->resolve(Request::create($origin.'/')) === $tenantId) {
                return $relative;
            }
        } catch (TenantNotResolvable) {
            // A validated external host is allowed as an explicit destination.
        }
        $canonicalOrigin = $this->storefront->origin($tenantId);
        if ($canonicalOrigin !== null && parse_url($canonicalOrigin, PHP_URL_HOST) === $host) {
            return $relative;
        }

        return $origin.$relative;
    }

    /** @param iterable<SeoRedirect> $rules */
    private function assertAvailable(iterable $rules, string $key, ?SeoRedirect $current = null): void
    {
        foreach ($rules as $rule) {
            $source = RedirectUrl::relative($rule->from_path);
            if ($rule !== $current && $source !== null && RedirectUrl::keys($source)[0] === $key) {
                throw $this->duplicate();
            }
        }
    }

    private function write(int $tenantId, callable $callback, bool $regenerate = true): mixed
    {
        try {
            return DB::transaction(function () use ($tenantId, $callback, $regenerate): mixed {
                $this->repository->lockTenant($tenantId);
                $result = $callback();
                if ($regenerate) {
                    GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();
                }

                return $result;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicate();
        }
    }

    private function duplicate(): SeoValidationException
    {
        return new SeoValidationException(__('seo::app.errors.duplicate-from-path'), 'duplicate_from_path');
    }

    private function loop(): SeoValidationException
    {
        return new SeoValidationException(__('seo::app.errors.loop-detected'), 'loop_detected');
    }
}
