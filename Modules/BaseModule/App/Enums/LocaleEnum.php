<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Enums;

enum LocaleEnum: string
{
    // Major world languages
    case English             = 'en';
    case Arabic              = 'ar';
    case French              = 'fr';
    case German              = 'de';
    case Spanish             = 'es';
    case Italian             = 'it';
    case Portuguese          = 'pt';
    case Russian             = 'ru';
    case Chinese             = 'zh';
    case Japanese            = 'ja';
    case Korean              = 'ko';
    case Turkish             = 'tr';
    case Dutch               = 'nl';
    case Polish              = 'pl';
    case Swedish             = 'sv';
    case Danish              = 'da';
    case Finnish             = 'fi';
    case Norwegian           = 'no';
    case Czech               = 'cs';
    case Hungarian           = 'hu';
    case Romanian            = 'ro';
    case Slovak              = 'sk';
    case Bulgarian           = 'bg';
    case Croatian            = 'hr';
    case Greek               = 'el';
    case Hebrew              = 'he';
    case Indonesian          = 'id';
    case Malay               = 'ms';
    case Thai                = 'th';
    case Vietnamese          = 'vi';
    case Ukrainian           = 'uk';
    case Persian             = 'fa';
    case Hindi               = 'hi';
    case Bengali             = 'bn';
    case Urdu                = 'ur';
    case Swahili             = 'sw';

    public static function default(): self
    {
        return self::English;
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public static function isValidValue(string $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::English    => 'English',
            self::Arabic     => 'Arabic',
            self::French     => 'French',
            self::German     => 'German',
            self::Spanish    => 'Spanish',
            self::Italian    => 'Italian',
            self::Portuguese => 'Portuguese',
            self::Russian    => 'Russian',
            self::Chinese    => 'Chinese',
            self::Japanese   => 'Japanese',
            self::Korean     => 'Korean',
            self::Turkish    => 'Turkish',
            self::Dutch      => 'Dutch',
            self::Polish     => 'Polish',
            self::Swedish    => 'Swedish',
            self::Danish     => 'Danish',
            self::Finnish    => 'Finnish',
            self::Norwegian  => 'Norwegian',
            self::Czech      => 'Czech',
            self::Hungarian  => 'Hungarian',
            self::Romanian   => 'Romanian',
            self::Slovak     => 'Slovak',
            self::Bulgarian  => 'Bulgarian',
            self::Croatian   => 'Croatian',
            self::Greek      => 'Greek',
            self::Hebrew     => 'Hebrew',
            self::Indonesian => 'Indonesian',
            self::Malay      => 'Malay',
            self::Thai       => 'Thai',
            self::Vietnamese => 'Vietnamese',
            self::Ukrainian  => 'Ukrainian',
            self::Persian    => 'Persian',
            self::Hindi      => 'Hindi',
            self::Bengali    => 'Bengali',
            self::Urdu       => 'Urdu',
            self::Swahili    => 'Swahili',
        };
    }

    public function nativeLabel(): string
    {
        return match ($this) {
            self::English    => 'English',
            self::Arabic     => 'العربية',
            self::French     => 'Français',
            self::German     => 'Deutsch',
            self::Spanish    => 'Español',
            self::Italian    => 'Italiano',
            self::Portuguese => 'Português',
            self::Russian    => 'Русский',
            self::Chinese    => '中文',
            self::Japanese   => '日本語',
            self::Korean     => '한국어',
            self::Turkish    => 'Türkçe',
            self::Dutch      => 'Nederlands',
            self::Polish     => 'Polski',
            self::Swedish    => 'Svenska',
            self::Danish     => 'Dansk',
            self::Finnish    => 'Suomi',
            self::Norwegian  => 'Norsk',
            self::Czech      => 'Čeština',
            self::Hungarian  => 'Magyar',
            self::Romanian   => 'Română',
            self::Slovak     => 'Slovenčina',
            self::Bulgarian  => 'Български',
            self::Croatian   => 'Hrvatski',
            self::Greek      => 'Ελληνικά',
            self::Hebrew     => 'עברית',
            self::Indonesian => 'Bahasa Indonesia',
            self::Malay      => 'Bahasa Melayu',
            self::Thai       => 'ภาษาไทย',
            self::Vietnamese => 'Tiếng Việt',
            self::Ukrainian  => 'Українська',
            self::Persian    => 'فارسی',
            self::Hindi      => 'हिन्दी',
            self::Bengali    => 'বাংলা',
            self::Urdu       => 'اردو',
            self::Swahili    => 'Kiswahili',
        };
    }

    /** Whether the locale is written right-to-left. */
    public function isRtl(): bool
    {
        return in_array($this, [self::Arabic, self::Hebrew, self::Persian, self::Urdu], true);
    }
}
