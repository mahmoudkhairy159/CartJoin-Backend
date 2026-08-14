<?php

namespace App\Helpers;

use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Modules\Core\App\Repositories\CoreConfigRepository;

class Core
{
    public function getACL()
    {
        return collect(config('acl'))
            ->sortBy('sort')
            ->map(function ($group) {
                return $this->localizePermissionGroup($group);
            })
            ->toArray();
    }

    public function getTenantACL()
    {
        return collect(config('tenant-acl'))
            ->sortBy('sort')
            ->map(function ($group) {
                return $this->localizePermissionGroup($group);
            })
            ->toArray();
    }

    public function getVendorACL()
    {
        return collect(config('vendor-acl'))
            ->sortBy('sort')
            ->map(function ($group) {
                return $this->localizePermissionGroup($group);
            })
            ->toArray();
    }

    /**
     * Localize permission group names and permission names at runtime
     */
    private function localizePermissionGroup(array $group): array
    {
        // Localize the group name if it's a translation key
        if (isset($group['name']) && $this->isTranslationKey($group['name'])) {
            $group['name'] = __($group['name']);
        }

        // Localize each permission name in the group
        if (isset($group['permissions']) && is_array($group['permissions'])) {
            $group['permissions'] = array_map(function ($permission) {
                if (isset($permission['name']) && $this->isTranslationKey($permission['name'])) {
                    $permission['name'] = __($permission['name']);
                }

                return $permission;
            }, $group['permissions']);
        }

        return $group;
    }

    /**
     * Check if a string is a translation key (contains ::)
     */
    private function isTranslationKey(string $string): bool
    {
        return str_contains($string, '::');
    }

    public function getSupportedLanguagesKeys()
    {
        return LaravelLocalization::getSupportedLanguagesKeys();
    }

    public function getCurrentLocaleName()
    {
        return LaravelLocalization::getCurrentLocaleName();
    }

    public function getCurrentLocale()
    {
        return LaravelLocalization::getCurrentLocale();
    }

    public function getLocalesOrder()
    {
        return LaravelLocalization::getLocalesOrder();
    }

    public function getCurrentLocaleDirection()
    {
        return LaravelLocalization::getCurrentLocaleDirection();
    }

    public function isGuestModeAllowed()
    {

        $mode = app(CoreConfigRepository::class)->where('key', 'mobile_app_client_guest_mode')->first();

        if (! $mode) {
            return false;
        }

        return (int) $mode->value;
    }
}
