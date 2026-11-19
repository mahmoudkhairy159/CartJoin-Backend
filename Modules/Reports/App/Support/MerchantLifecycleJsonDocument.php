<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

final class MerchantLifecycleJsonDocument
{
    public static function normalize(array $document): array
    {
        if (! is_array($document['data'] ?? null)) {
            return $document;
        }
        foreach ([['activation', 'businesses', 'milestones'], ['activation', 'workspaces', 'milestones'],
            ['billing_recovery', 'episodes'], ['billing_recovery', 'event_counts'], ['coverage', 'sources']] as $path) {
            $value = &$document['data'];
            foreach ($path as $key) {
                if (! is_array($value) || ! array_key_exists($key, $value)) {
                    unset($value);

                    continue 2;
                }
                $value = &$value[$key];
            }
            if ($value === []) {
                $value = new \stdClass;
            } elseif (is_array($value) && array_is_list($value)) {
                throw new \DomainException('Lifecycle dictionaries cannot contain lists.');
            } elseif (! is_array($value) && ! $value instanceof \stdClass) {
                throw new \DomainException('Invalid lifecycle dictionary.');
            }
            unset($value);
        }

        return $document;
    }
}
