<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

final class ApplicationDuplicateKey
{
    public static function make(string $name, string $phone): string
    {
        $name = \Normalizer::normalize($name, \Normalizer::FORM_KC) ?: $name;
        $name = preg_replace('/\s+/u', ' ', trim(mb_strtolower($name))) ?? $name;

        return hash('sha256', $phone."\n".$name);
    }
}
