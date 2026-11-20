<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Repositories\StorefrontDesignRepository;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class StorefrontDesignService implements StorefrontDesignServiceInterface
{
    private const BASELINE_COLORS = [
        'noir' => ['background' => '#0b0b0c', 'text' => '#f2efe9', 'accent' => '#d8b978', 'accent_text' => '#0b0b0c'],
        'ivory' => ['background' => '#f3f0ed', 'text' => '#181615', 'accent' => '#735724', 'accent_text' => '#faf8f6'],
    ];

    public function __construct(
        private StorefrontDesignRepository $repository,
        private TenantContextInterface $tenantContext,
        private BannerServiceInterface $banners,
    ) {}

    public function editor(int $tenantId): array
    {
        return $this->state($tenantId, $this->repository->findForTenant($tenantId));
    }

    public function published(int $tenantId): object
    {
        return (object) ($this->repository->findForTenant($tenantId)?->published ?? []);
    }

    public function previewTenantKey(int $tenantId): string
    {
        return hash_hmac('sha256', 'storefront-design:'.$tenantId, (string) config('app.key'));
    }

    public function previewContext(int $tenantId, ?Tenant $tenant = null): array
    {
        return [
            'preview_url' => $this->previewUrl($tenantId, $tenant),
            'preview_tenant_key' => $this->previewTenantKey($tenantId),
        ];
    }

    public function saveDraft(int $tenantId, int $revision, array $design): array
    {
        $draft = $this->withoutInheritedValues($design);
        if (isset($draft['sections'])) {
            $draft['sections'] = array_map(static fn ($visible): bool => (bool) $visible, $draft['sections']);
        }

        return $this->mutate($tenantId, $revision, fn () => ['draft' => $draft]);
    }

    public function publish(int $tenantId, int $revision): array
    {
        return $this->mutate($tenantId, $revision, function (StorefrontDesign $row): array {
            $this->validateContrast($row->draft);
            $this->banners->publishPending((int) $row->tenant_id);

            return ['published' => $row->draft];
        });
    }

    public function resetDraft(int $tenantId, int $revision): array
    {
        return $this->saveDraft($tenantId, $revision, []);
    }

    private function mutate(int $tenantId, int $revision, callable $change): array
    {
        return DB::transaction(function () use ($tenantId, $revision, $change): array {
            $row = $this->repository->lockForTenant($tenantId);
            if ($row->revision !== $revision) {
                throw new ConflictHttpException(__('storefront::app.design.conflict'));
            }

            $row->update(['revision' => $revision + 1] + $change($row));

            return $this->state($tenantId, $row);
        }, 3);
    }

    private function state(int $tenantId, ?StorefrontDesign $row): array
    {
        return [
            'draft' => (object) ($row?->draft ?? []),
            'published' => (object) ($row?->published ?? []),
            'revision' => $row?->revision ?? 0,
            ...$this->previewContext($tenantId),
            'has_banner_changes' => $this->banners->hasPendingPublication($tenantId),
            'preview_banners' => $this->banners->previewBanners($tenantId),
        ];
    }

    private function previewUrl(int $tenantId, ?Tenant $tenant): ?string
    {
        $origins = config('storefront.preview_origins', []);
        $origin = is_array($origins) ? ($origins[$tenantId] ?? null) : null;

        $tenant ??= $this->tenantContext->tenant();
        // The existing flagship deployment has a dedicated storefront host.
        if ($origin === null
            && parse_url((string) config('app.url'), PHP_URL_HOST) === 'app-cart-join.mahmoud-khairy.com'
            && (int) $tenant?->getKey() === $tenantId
            && strtolower((string) $tenant?->code) === 'ten001') {
            $origin = 'https://cart-join.mahmoud-khairy.com';
        }

        if (! is_string($origin) || filter_var($origin, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($origin);
        if (! is_array($parts)
            || ! isset($parts['host'], $parts['scheme'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []
            || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }

        $host = strtolower($parts['host']);
        $loopback = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');

        if ($parts['scheme'] === 'https' || ($parts['scheme'] === 'http' && $loopback && app()->environment(['local', 'testing']))) {
            return rtrim($origin, '/');
        }

        return null;
    }

    private function withoutInheritedValues(array $values): array
    {
        foreach ($values as $name => $value) {
            $value = is_array($value) ? $this->withoutInheritedValues($value) : $value;
            if ($value === null || $value === '' || $value === []) {
                unset($values[$name]);
            } else {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    private function validateContrast(array $design): void
    {
        $errors = [];
        foreach (self::BASELINE_COLORS as $theme => $defaults) {
            $colors = ($design['colors'][$theme] ?? []) + $defaults;
            foreach (['text' => 'background', 'accent_text' => 'accent'] as $text => $surface) {
                $luminances = [$this->luminance($colors[$text]), $this->luminance($colors[$surface])];
                if ((max($luminances) + 0.05) / (min($luminances) + 0.05) < 4.5) {
                    $errors["design.colors.$theme.$text"] = __('storefront::app.design.contrast');
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(static function (string $component): float {
            $component = hexdec($component) / 255;

            return $component <= 0.04045 ? $component / 12.92 : (($component + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
