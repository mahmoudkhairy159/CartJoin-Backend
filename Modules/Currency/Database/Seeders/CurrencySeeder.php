<?php

declare(strict_types=1);

namespace Modules\Currency\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Currency\App\Models\Currency;

class CurrencySeeder extends Seeder
{
    use ReportsSeederStatistics;

    /** Currencies left active after seeding (Egypt, Saudi Arabia, US). */
    private const ACTIVE_CURRENCIES = ['EGP', 'SAR', 'USD'];

    public function run(): void
    {
        $filePath = database_path('data/currencies.json');

        if (! is_file($filePath)) {
            $this->command?->error('CurrencySeeder: database/data/currencies.json is missing.');

            return;
        }

        $currencies = json_decode((string) file_get_contents($filePath), true);

        if (! is_array($currencies)) {
            $this->command?->error('CurrencySeeder: currencies.json could not be decoded.');

            return;
        }

        $withBothLocales = 0;

        foreach ($currencies as $row) {
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            if ($code === '') {
                continue;
            }

            $enName = trim((string) ($row['translations']['en'] ?? $row['name'] ?? $code));
            $arName = trim((string) ($row['translations']['ar'] ?? ''));

            if ($enName === '' || $arName === '') {
                $this->command?->warn("CurrencySeeder: skipping {$code} — missing en/ar name.");

                continue;
            }

            $currency = Currency::updateOrCreate(
                ['code' => $code],
                [
                    'symbol' => trim((string) ($row['symbol'] ?? $code)) ?: $code,
                    'exchange_rate' => (string) ($row['exchange_rate'] ?? '1.000000'),
                    'is_active' => (int) ($row['is_active'] ?? 1),
                ]
            );

            // Persist both locales explicitly so re-seeds always refresh translations.
            $currency->translateOrNew('en')->name = $enName;
            $currency->translateOrNew('ar')->name = $arName;
            $currency->save();

            $withBothLocales++;
        }

        // Keep every currency row, but only the markets the platform
        // operates in stay active: Egypt, Saudi Arabia and the United
        // States. Everything else is seeded inactive.
        Currency::query()->withoutGlobalScopes()->update(['is_active' => 0]);
        Currency::query()->withoutGlobalScopes()->whereIn('code', self::ACTIVE_CURRENCIES)->update(['is_active' => 1]);

        $this->seedStatistics('CurrencySeeder', [
            'Currencies in JSON' => count($currencies),
            'Seeded with en+ar names' => $withBothLocales,
            'Rows in currencies' => Currency::count(),
            'Translation rows' => DB::table('currency_translations')->count(),
        ]);
    }
}
