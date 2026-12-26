<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Contracts\CoreConfigRepositoryInterface;
use Modules\Core\App\Enums\ConfigValueType;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Core\App\Support\ConfigRegistry;
use Modules\Core\App\Support\EffectiveCoreConfigValue;
use Modules\Settings\App\Services\SettingRevisions;

class CoreConfigRepository extends CustomBaseRepository implements CoreConfigRepositoryInterface
{
    /**
     * Config path of the registry this repository is backed by, read through
     * the shared ConfigRegistry accessor rather than a bare config() call.
     */
    public const REGISTRY = 'core_config';

    public function model(): string
    {
        return CoreConfig::class;
    }

    /**
     * CoreConfig keys are stored as rows, not via the inherited CRUD file
     * pipeline. Declaring no file fields keeps CustomBaseRepository's
     * createOne/updateOne/deleteOne from looking for an 'image' upload.
     */
    protected function fileFields(): array
    {
        return [];
    }

    public function getConfigs(): array
    {
        return $this->withEffectiveValues($this->getConfigsArray());
    }

    public function getValue(string $key): string|bool|float|int|null
    {
        $definition = ConfigRegistry::get(self::REGISTRY, $key);

        return $definition === null ? null : EffectiveCoreConfigValue::resolve($definition, $this->configRows()->get($key)?->value)['value'];
    }

    public function updateConfigs($requestConfigs, ?int $expectedRevision = null): bool
    {
        $configs = $this->getConfigsArray();
        $updates = [];
        $stagedFiles = [];
        $oldFiles = [];

        try {
            foreach ($requestConfigs as $key => $requestConfig) {
                if (! array_key_exists($key, $configs)) {
                    continue;
                }

                $config = $configs[$key];
                $data = [
                    'key' => $key,
                    'section' => $config['section'],
                    'type' => $config['type'],
                    'display_name' => $config['display_name'],
                ];

                $type = ConfigValueType::tryFrom((string) $config['type']);

                if ($type === ConfigValueType::FILE) {
                    $existing = $this->model->where('key', $key)->first();

                    $data['value'] = $this->uploadFile($requestConfig, CoreConfig::FILES_DIRECTORY);
                    $stagedFiles[] = $data['value'];

                    if ($existing?->value) {
                        $oldFiles[] = $existing->value;
                    }
                } else {
                    // normalizeForStorage, not a bare assignment: `(string) false`
                    // is '' in PHP, so a client sending a JSON boolean would
                    // otherwise persist an empty string. Same rule the Settings
                    // registry applies — one implementation, in ConfigValueType.
                    $data['value'] = $type?->normalizeForStorage($requestConfig) ?? $requestConfig;
                }

                $updates[] = $data;
            }

            DB::transaction(function () use ($updates, $expectedRevision) {
                $revisions = app(SettingRevisions::class);
                $head = $revisions->lock('core', null, $expectedRevision);
                $before = $this->getConfigs();
                foreach ($updates as $data) {
                    $this->model->updateOrCreate(['key' => $data['key']], $data);
                }
                $after = $this->getConfigs();
                $changes = [];
                $nonRestorable = [];
                foreach ($updates as $data) {
                    $key = $data['key'];
                    if ($data['type'] === ConfigValueType::FILE->value || ($before[$key]['is_encrypted'] ?? false)) {
                        $nonRestorable[] = $key;

                        continue;
                    }
                    $old = $before[$key]['value'] ?? null;
                    $new = $after[$key]['value'] ?? null;
                    if ($old !== $new) {
                        $changes[$key] = ['old' => $old, 'new' => $new];
                    }
                }
                $revisions->record($head, $changes, $nonRestorable);
            });

            $this->deleteMultipleFiles(array_unique($oldFiles));
        } catch (\Throwable $throwable) {
            $this->deleteMultipleFiles($stagedFiles);

            throw $throwable;
        }

        return true;
    }

    private function getConfigsArray()
    {
        return ConfigRegistry::all(self::REGISTRY);
    }

    /** @return Collection<string, CoreConfig> */
    private function configRows(): Collection
    {
        $rows = app(ReferenceDataCache::class)->remember('core-config', null, 'registry-values', fn (): array => $this->model
            ->newQuery()->get(['key', 'value', 'type', 'section'])
            ->map(fn (CoreConfig $row): array => $row->getAttributes())->all());

        return collect($rows)->map(fn (array $row): CoreConfig => $this->model->newFromBuilder($row))->keyBy('key');
    }

    private function withEffectiveValues(array $configs): array
    {
        $rows = $this->configRows();
        foreach ($configs as $key => &$definition) {
            $row = $rows->get($key);
            $effective = EffectiveCoreConfigValue::resolve($definition, $row?->value);
            $definition['source'] = $effective['source'];
            if ($row !== null || isset($definition['fallback_config'])) {
                $value = $effective['value'];
                $definition['value'] = match (ConfigValueType::tryFrom((string) $definition['type'])) {
                    ConfigValueType::FILE => $row?->url,
                    ConfigValueType::BOOLEAN => (int) $value,
                    ConfigValueType::NUMBER => (float) $value,
                    default => $value,
                };
            }
            unset($definition['fallback_config']);
            unset($definition['stored_upper_bound']);
        }

        return $configs;
    }

    public function getAllTenantConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getAllClientConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebTenantConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileTenantConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebClientConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileClientConfigs(): array
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getConfigsBySections($allowedSections)
    {
        $configs = array_filter($this->getConfigsArray(), function ($config) use ($allowedSections) {
            return in_array($config['section'], $allowedSections);
        });

        return array_map(function ($config) {
            // Localized display name: resolved per request locale from the
            // module lang files (Accept-Language), with the English registry
            // string as the fallback so a missing translation degrades to the
            // current behaviour instead of leaking the lang key.
            $transKey = 'core::app.configs.entries.'.($config['key'] ?? '');
            $translated = __($transKey);
            $config['display_name'] = is_string($translated) && $translated !== $transKey
                ? $translated
                : $config['display_name'];

            unset($config['validation']);
            unset($config['section']);
            unset($config['key']);
            unset($config['source']);

            return $config;
        }, $this->withEffectiveValues($configs));
    }

    public function getClientTermsConfigs(): array
    {
        $allowedSections = [
            CoreConfig::SECTION_TYPE_CLIENT_TERMS,
        ];

        $configs = $this->getConfigsBySections($allowedSections);

        $locale = app()->getLocale();

        $privacy_policy_key = 'privacy_policy_client_'.$locale;
        $terms_of_services_key = 'terms_of_services_client_'.$locale;
        $cancellation_policy_key = 'cancellation_policy_client_'.$locale;

        return [
            'privacy_policy' => $configs[$privacy_policy_key]['value'] ?? '',
            'terms_of_services' => $configs[$terms_of_services_key]['value'] ?? '',
            'cancellation_policy' => $configs[$cancellation_policy_key]['value'] ?? '',
        ];
    }

    public function getTenantTermsConfigs(): array
    {
        $allowedSections = [
            CoreConfig::SECTION_TYPE_TERMS,
        ];

        $configs = $this->getConfigsBySections($allowedSections);

        $locale = app()->getLocale();

        $privacy_policy_key = 'privacy_policy_'.$locale;
        $terms_of_services_key = 'terms_of_services_'.$locale;
        $cancellation_policy_key = 'cancellation_policy_'.$locale;

        return [
            'privacy_policy' => $configs[$privacy_policy_key]['value'] ?? '',
            'terms_of_services' => $configs[$terms_of_services_key]['value'] ?? '',
            'cancellation_policy' => $configs[$cancellation_policy_key]['value'] ?? '',
        ];
    }
}
