<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Storefront\App\Contracts\StorefrontDesignPublicationRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsRepositoryInterface;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontDesignPublication;
use Modules\Storefront\App\Support\HomeConfigRules;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class StorefrontDesignService implements StorefrontDesignServiceInterface
{
    private const BASELINE_COLORS = [
        'noir' => ['background' => '#0b0b0c', 'text' => '#f2efe9', 'accent' => '#d8b978', 'accent_text' => '#0b0b0c'],
        'ivory' => ['background' => '#f3f0ed', 'text' => '#181615', 'accent' => '#735724', 'accent_text' => '#faf8f6'],
    ];

    public function __construct(
        private StorefrontDesignRepositoryInterface $repository,
        private TenantContextInterface $tenantContext,
        private BannerServiceInterface $banners,
        private TenantDomainServiceInterface $domains,
        private StorefrontDesignPublicationRepositoryInterface $publications,
        private StorefrontSettingsRepositoryInterface $settings,
        private AuditLogServiceInterface $audit,
        private SettingRevisions $settingRevisions,
    ) {}

    public function editor(int $tenantId): array
    {
        return $this->state($tenantId, $this->repository->findForTenant($tenantId));
    }

    public function uploadAsset(int $tenantId, string $asset, UploadedFile $file): array
    {
        $directory = 'storefront-design/'.$tenantId.'/'.$asset;
        $name = Str::uuid().'.'.$file->guessExtension();
        $path = Storage::disk('public')->putFileAs($directory, $file, $name);
        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('basemodule::app.validation-error-message')]);
        }

        return ['url' => route('user-api.storefront.design.assets.show', [
            'tenant' => $tenantId,
            'asset' => $asset,
            'file' => $name,
        ])];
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

        return $this->mutate($tenantId, $revision, StorefrontPublicationScope::DESIGN, 'draft_saved',
            fn (StorefrontDesign $row) => ['draft' => Arr::except($draft, ['home_config', 'footer']) + Arr::only($row->draft, ['home_config', 'footer'])]);
    }

    public function publish(int $tenantId, int $revision): array
    {
        return $this->mutate($tenantId, $revision, StorefrontPublicationScope::DESIGN, 'published', function (StorefrontDesign $row): array {
            $this->validateContrast($row->draft);
            $this->banners->publishPending((int) $row->tenant_id);

            return ['published' => Arr::except($row->draft, ['home_config']) + Arr::only($row->published, ['home_config', 'footer'])];
        });
    }

    public function resetDraft(int $tenantId, int $revision): array
    {
        return $this->mutate($tenantId, $revision, StorefrontPublicationScope::DESIGN, 'draft_reset',
            fn (StorefrontDesign $row): array => ['draft' => Arr::only($row->draft, ['home_config']) + Arr::only($row->published, ['footer'])]);
    }

    public function homeEditor(int $tenantId): array
    {
        return $this->homeState($tenantId, $this->repository->findForTenant($tenantId));
    }

    public function saveHomeDraft(int $tenantId, int $revision, array $homeConfig): array
    {
        return $this->mutate($tenantId, $revision, StorefrontPublicationScope::HOME, 'draft_saved',
            fn (StorefrontDesign $row) => ['draft' => ['home_config' => $homeConfig] + $row->draft]);
    }

    public function previewHomeDraft(int $tenantId, int $revision): array
    {
        $row = $this->repository->findForTenant($tenantId);
        $this->assertRevision($revision, $row?->revision ?? 0);

        return $this->validatedHomeDraft($tenantId, $row);
    }

    public function publishHome(int $tenantId, int $revision): array
    {
        return $this->mutate($tenantId, $revision, StorefrontPublicationScope::HOME, 'published', function (StorefrontDesign $row) use ($tenantId): array {
            $homeConfig = $this->validatedHomeDraft($tenantId, $row);

            return [
                'draft' => ['home_config' => $homeConfig] + $row->draft,
                'published' => ['home_config' => $homeConfig] + $row->published,
            ];
        });
    }

    public function revisions(int $tenantId, StorefrontPublicationScope $scope): array
    {
        return $this->publications->listForScope($tenantId, $scope)->map(static fn (StorefrontDesignPublication $item) => [
            'id' => $item->id,
            'revision' => $item->revision,
            'scope' => $item->scope->label(),
            'actor_id' => $item->actor_id,
            'published_at' => $item->published_at->toIso8601String(),
        ])->all();
    }

    public function restoreRevision(int $tenantId, int $revision, int $publicationId, StorefrontPublicationScope $scope): array
    {
        $publication = $this->publications->findForScope($tenantId, $publicationId, $scope);
        $snapshot = $publication->snapshot['design'] ?? [];
        if ($scope === StorefrontPublicationScope::DESIGN && ! array_key_exists('footer', $snapshot)) {
            $snapshot['footer'] = ($publication->snapshot['legacy'] ?? []) + $this->legacyPresentation($tenantId);
            $snapshot['footer'] = Arr::only($snapshot['footer'], ['social_links', 'footer_copyright_text']);
        }

        return $this->mutate($tenantId, $revision, $scope, 'draft_restored', function (StorefrontDesign $row) use ($snapshot, $scope): array {
            if ($scope === StorefrontPublicationScope::HOME) {
                return ['draft' => ['home_config' => $snapshot['home_config'] ?? ['sections' => []]] + $row->draft];
            }

            return ['draft' => Arr::except($snapshot, ['home_config']) + Arr::only($row->draft, ['home_config'])];
        }, ['restored_revision' => $publication->revision]);
    }

    private function mutate(int $tenantId, int $revision, StorefrontPublicationScope $scope, string $action, callable $change, array $auditProperties = []): array
    {
        return DB::transaction(function () use ($tenantId, $revision, $scope, $action, $change, $auditProperties): array {
            $row = $this->repository->lockForTenant($tenantId);
            $this->assertRevision($revision, $row->revision);
            $values = $change($row);
            $actor = Auth::guard('tenant-api')->user();
            if (array_key_exists('draft', $values) && ($row->draft['footer'] ?? null) !== ($values['draft']['footer'] ?? null)) {
                $this->settingRevisions->advanceRelated('storefront', $tenantId);
            }
            if (array_key_exists('published', $values) && ! $this->publications->baselineExists($tenantId)) {
                $this->publications->record($row, StorefrontPublicationScope::BASELINE, $this->legacyPresentation($tenantId));
            }
            $this->repository->saveRevision($row, $values);
            if (array_key_exists('published', $values)) {
                $this->publications->record($row, $scope, $this->legacyPresentation($tenantId), $actor?->id);
            }
            $this->audit->recordTransactional($tenantId, 'storefront.'.$scope->label().'.'.$action,
                $row, ['revision' => $row->revision] + $auditProperties, $actor);

            return $scope === StorefrontPublicationScope::HOME ? $this->homeState($tenantId, $row) : $this->state($tenantId, $row);
        }, 3);
    }

    private function assertRevision(int $expected, int $actual): void
    {
        if ($expected !== $actual) {
            throw new ConflictHttpException(__('storefront::app.design.conflict'));
        }
    }

    private function homeState(int $tenantId, ?StorefrontDesign $row): array
    {
        return [
            'home_config' => $this->homeDraft($tenantId, $row),
            'published_home_config' => $row?->published['home_config'] ?? null,
            'revision' => $row?->revision ?? 0,
            ...$this->previewContext($tenantId),
        ];
    }

    private function homeDraft(int $tenantId, ?StorefrontDesign $row): array
    {
        $draft = $row?->draft['home_config'] ?? $this->settings->findByTenantId($tenantId)?->home_config;

        return ['sections' => $draft['sections'] ?? []];
    }

    private function validatedHomeDraft(int $tenantId, ?StorefrontDesign $row): array
    {
        $draft = $this->homeDraft($tenantId, $row);

        return Validator::make(['home_config' => $draft], HomeConfigRules::forTenant($tenantId, required: true))
            ->validate()['home_config'];
    }

    private function legacyPresentation(int $tenantId): array
    {
        $legacy = $this->settings->findByTenantId($tenantId);

        return [
            'logo' => $legacy?->logo,
            'favicon' => $legacy?->favicon,
            'announcement_bar_text' => $legacy?->announcement_bar_text,
            'footer_copyright_text' => $legacy?->footer_copyright_text,
            'social_links' => $legacy?->social_links,
            'home_config' => $legacy?->home_config,
        ];
    }

    private function state(int $tenantId, ?StorefrontDesign $row): array
    {
        return [
            'draft' => (object) (Arr::except($row?->draft ?? [], ['home_config']) + [
                'footer' => $row?->published['footer'] ?? Arr::only($this->legacyPresentation($tenantId), ['social_links', 'footer_copyright_text']),
            ]),
            'published' => (object) Arr::except($row?->published ?? [], ['home_config']),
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
        $origin ??= $this->domains->canonicalUrl($tenantId);

        $tenant ??= $this->tenantContext->tenant();
        // The existing flagship deployment has a dedicated storefront host.
        if ($origin === null
            && parse_url((string) config('app.url'), PHP_URL_HOST) === 'app.cartjoin.com'
            && (int) $tenant?->getKey() === $tenantId
            && strtolower((string) $tenant?->code) === 'ten001') {
            $origin = 'https://cartjoin.com';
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

    public function assetResponse(int $tenant, string $asset, string $file): StreamedResponse
    {
        abort_unless($tenant === $this->tenantContext->id(), 404);
        abort_unless(in_array($asset, ['logo_url', 'favicon_url', 'share_image_url'], true), 404);
        abort_unless(preg_match('/^[0-9a-f-]{36}\.(?:png|jpg|jpeg|gif|webp)$/iD', $file) === 1, 404);

        $path = 'storefront-design/'.$tenant.'/'.$asset.'/'.$file;
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
