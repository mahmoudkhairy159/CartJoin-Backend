<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Enums\ConfigValueType;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Core\App\Support\ConfigRegistry;

class CoreConfigRepository extends CustomBaseRepository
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

    public function getConfigs()
    {
        $configs = $this->getConfigsArray();
        foreach ($this->configRows() as $config) {
            if (array_key_exists($config->key, $configs)) {
                $configs[$config->key]['value'] = $this->castValue($config);
            }
        }

        return $configs;
    }

    /**
     * Cast a persisted config row's value to its declared registry type.
     *
     * Shared by the admin registry read (getConfigs) and the section-filtered
     * reads (getConfigsBySections), so admin and tenant/user clients see the
     * same JSON type for the same key. The type-to-PHP mapping itself lives in
     * ConfigValueType — the same enum the Settings registry uses. Core keeps
     * the NUMERIC wire form (booleans as 0/1, numbers as float) that its
     * clients are integrated against; see ConfigValueType::castNumeric().
     *
     * FILE is resolved here rather than in the enum because turning a stored
     * path into a public URL needs the model instance.
     */
    private function castValue(CoreConfig $config): mixed
    {
        if ($config->type === ConfigValueType::FILE->value) {
            return $config->url;
        }

        $type = ConfigValueType::tryFrom((string) $config->type);

        // A string (or unrecognised) type is passed through untouched, nulls
        // included; a null boolean/number still collapses to 0 / 0.0 exactly
        // as the previous inline match did.
        if ($type === null || $type === ConfigValueType::STRING) {
            return $config->value;
        }

        return $type->castNumeric((string) $config->value);
    }

    public function updateConfigs($requestConfigs)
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

            DB::transaction(function () use ($updates) {
                foreach ($updates as $data) {
                    $this->model->updateOrCreate(['key' => $data['key']], $data);
                }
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

    /** @return list<CoreConfig> */
    private function configRows(): array
    {
        $rows = app(ReferenceDataCache::class)->remember('core-config', null, 'registry-values', fn (): array => $this->model
            ->newQuery()->get(['key', 'value', 'type', 'section'])
            ->map(fn (CoreConfig $row): array => $row->getAttributes())->all());

        return array_map(fn (array $row): CoreConfig => $this->model->newFromBuilder($row), $rows);
    }

    public function getAllTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getAllClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getConfigsBySections($allowedSections)
    {
        $configs = $this->getConfigsArray();
        foreach ($this->configRows() as $config) {
            if (in_array($config->section, $allowedSections, true) && array_key_exists($config->key, $configs)) {
                $configs[$config->key]['value'] = $this->castValue($config);
            }
        }
        $configs = array_filter($configs, function ($config) use ($allowedSections) {
            return in_array($config['section'], $allowedSections);
        });
        $configs = array_map(function ($config) {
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

            return $config;
        }, $configs);

        return $configs;
    }

    public function getClientTermsConfigs()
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

    public function getTenantTermsConfigs()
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
