<?php

declare(strict_types=1);

namespace App\Support;

final class CatalogSearchText
{
    private const ARABIC_REPLACEMENTS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي',
        'ـ' => '', 'ً' => '', 'ٌ' => '', 'ٍ' => '', 'َ' => '', 'ُ' => '',
        'ِ' => '', 'ّ' => '', 'ْ' => '', 'ٰ' => '',
    ];

    public static function normalize(string $keyword): string
    {
        return mb_strtolower(strtr($keyword, self::ARABIC_REPLACEMENTS));
    }

    public static function containsPattern(string $term): string
    {
        return '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /** Build an expression for a fixed, code-owned column identifier. */
    public static function column(string $column, bool $arabic): string
    {
        if ($arabic) {
            foreach (self::ARABIC_REPLACEMENTS as $from => $to) {
                $column = "REPLACE({$column}, '{$from}', '{$to}')";
            }
        }

        return "LOWER({$column})";
    }
}
