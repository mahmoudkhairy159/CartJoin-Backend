<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Observers;

use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;

class TenantObserver
{
    public function creating(Tenant $tenant): void
    {
        if (! empty($tenant->code)) {
            return;
        }

        $locale = 'en';
        $nameForCode = null;

        $translation = $tenant->translate($locale, false);
        if ($translation && ! empty($translation->name)) {
            $nameForCode = $translation->name;
        } else {
            $translations = $tenant->getTranslations();
            if (! empty($translations[$locale]['name'])) {
                $nameForCode = $translations[$locale]['name'];
            }
        }

        $tenant->code = $this->generateUniqueCode($nameForCode ?? Str::random(8));
    }

    private function generateUniqueCode(string $code): string
    {
        $baseCode = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $code));
        $baseCode = preg_replace('/\s+/', '_', trim($baseCode));

        if (strlen($baseCode) < 6) {
            $baseCode = $baseCode.'_admin';
        }

        $baseCode = substr($baseCode, 0, 250);

        $uniqueCode = $baseCode;
        $counter = 1;

        while (Tenant::where('code', $uniqueCode)->exists()) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $uniqueCode = substr($baseCode, 0, $maxLength).$suffix;
            $counter++;
        }

        return $uniqueCode;
    }
}
