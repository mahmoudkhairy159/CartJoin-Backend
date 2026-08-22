<?php

declare(strict_types=1);

namespace Modules\Currency\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Currency\App\Models\Currency;

class CurrencySeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Known exchange rates relative to USD. Codes absent from this map
     * default to 1.000000 so countries can still resolve currency_id.
     *
     * @var array<string, string>
     */
    private const EXCHANGE_RATES = [
        'USD' => '1.000000',
        'EUR' => '0.920000',
        'GBP' => '0.790000',
        'EGP' => '47.600000',
        'SAR' => '3.750000',
        'AED' => '3.672500',
        'KWD' => '0.307500',
        'QAR' => '3.640000',
        'BHD' => '0.377000',
        'OMR' => '0.385000',
        'JOD' => '0.709000',
        'JPY' => '150.000000',
        'CNY' => '7.200000',
        'INR' => '83.000000',
    ];

    /**
     * Optional Arabic display names for common currencies.
     *
     * @var array<string, string>
     */
    private const ARABIC_NAMES = [
        'USD' => 'دولار أمريكي',
        'EUR' => 'يورو',
        'GBP' => 'جنيه إسترليني',
        'EGP' => 'جنيه مصري',
        'SAR' => 'ريال سعودي',
        'AED' => 'درهم إماراتي',
        'KWD' => 'دينار كويتي',
        'QAR' => 'ريال قطري',
        'BHD' => 'دينار بحريني',
        'OMR' => 'ريال عماني',
        'JOD' => 'دينار أردني',
        'JPY' => 'ين ياباني',
        'CNY' => 'يوان صيني',
        'INR' => 'روبية هندية',
    ];

    public function run(): void
    {
        $filePath = database_path('data/countries.json');
        $countries = json_decode((string) file_get_contents($filePath), true);

        if (! is_array($countries)) {
            $this->command?->error('CurrencySeeder: countries.json could not be decoded.');

            return;
        }

        $currencies = [];
        foreach ($countries as $country) {
            $code = strtoupper(trim((string) ($country['currency'] ?? '')));
            if ($code === '' || isset($currencies[$code])) {
                continue;
            }

            $name = trim((string) ($country['currency_name'] ?? $code));
            $currencies[$code] = [
                'code' => $code,
                'symbol' => trim((string) ($country['currency_symbol'] ?? $code)) ?: $code,
                'exchange_rate' => self::EXCHANGE_RATES[$code] ?? '1.000000',
                'is_active' => 1,
                'en' => ['name' => $name !== '' ? $name : $code],
                'ar' => ['name' => self::ARABIC_NAMES[$code] ?? ($name !== '' ? $name : $code)],
            ];
        }

        ksort($currencies);

        foreach ($currencies as $currency) {
            Currency::updateOrCreate(
                ['code' => $currency['code']],
                $currency
            );
        }

        $this->seedStatistics('CurrencySeeder', [
            'Unique currencies from countries.json' => count($currencies),
            'Rows in currencies' => Currency::count(),
        ]);
    }
}
