<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

/** Restore the documented JSON dictionary shape after Eloquent's associative JSON cast. */
final class OrderOperationsJsonDocument
{
    private const DICTIONARIES = [
        ['data', 'lifecycle_as_of', 'by_state'],
        ['data', 'sla', 'unmonitored_placed_orders'],
        ['data', 'coverage', 'source_populations'],
    ];

    public static function normalize(array $document): array
    {
        foreach (self::DICTIONARIES as $path) {
            $value = &$document;
            foreach ($path as $key) {
                if (! is_array($value) || ! array_key_exists($key, $value)) {
                    unset($value);

                    continue 2;
                }
                $value = &$value[$key];
            }
            if ($value === []) {
                $value = new \stdClass;
            } elseif (is_array($value)) {
                if (array_is_list($value)) {
                    throw new \DomainException('Operational JSON dictionaries cannot contain a nonempty list.');
                }
            } elseif (! $value instanceof \stdClass) {
                throw new \DomainException('Operational JSON dictionary has an invalid representation.');
            }
            unset($value);
        }

        return $document;
    }
}
