<?php

namespace Modules\Core\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\CoreConfig;

class CoreConfigRepository extends CustomBaseRepository
{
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
        $databaseConfigs = $this->model->all();

        foreach ($databaseConfigs as $config) {
            if (array_key_exists($config->key, $configs)) {
                if ($config->type == CoreConfig::TYPE_FILE) {
                    $configs[$config->key]['value'] = $config->url;
                } elseif ($config->type == CoreConfig::TYPE_BOOLEAN) {
                    $configs[$config->key]['value'] = (int) $config->value;
                } elseif ($config->type == CoreConfig::TYPE_NUMBER) {
                    $configs[$config->key]['value'] = (float) $config->value;
                } else {
                    $configs[$config->key]['value'] = $config->value;
                }
            }
        }

        return $configs;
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

                if ($config['type'] == 'file') {
                    $existing = $this->model->where('key', $key)->first();

                    $data['value'] = $this->uploadFile($requestConfig, CoreConfig::FILES_DIRECTORY);
                    $stagedFiles[] = $data['value'];

                    if ($existing?->value) {
                        $oldFiles[] = $existing->value;
                    }
                } else {
                    $data['value'] = $requestConfig;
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
        return config('core_config');
    }

    public function getAllTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getAllClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileTenantConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,
            CoreConfig::SECTION_TYPE_MOBILE,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getWebClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,

        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getMobileClientConfigs()
    {

        $allowedSections = [
            CoreConfig::SECTION_TYPE_GENERAL,
            CoreConfig::SECTION_TYPE_CONTACTS,
            CoreConfig::SECTION_TYPE_CLIENT_MOBILE,
        ];

        return $this->getConfigsBySections($allowedSections);
    }

    public function getConfigsBySections($allowedSections)
    {

        $configs = $this->getConfigsArray();
        $databaseConfigs = $this->model->whereIn('section', $allowedSections)->get();

        foreach ($databaseConfigs as $config) {
            if (array_key_exists($config->key, $configs)) {
                if ($config->type == CoreConfig::TYPE_FILE) {
                    $configs[$config->key]['value'] = $config->url;
                } elseif ($config->type == CoreConfig::TYPE_BOOLEAN) {
                    $configs[$config->key]['value'] = (bool) $config->value;
                } elseif ($config->type == CoreConfig::TYPE_NUMBER) {
                    $configs[$config->key]['value'] = (float) $config->value;
                } else {
                    $configs[$config->key]['value'] = $config->value;
                }
            }
        }
        $configs = array_filter($configs, function ($config) use ($allowedSections) {
            return in_array($config['section'], $allowedSections);
        });
        $configs = array_map(function ($config) {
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
