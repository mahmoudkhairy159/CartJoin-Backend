<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Models\Color;

class ColorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $filePath = database_path('data/colors.json');

        if (! is_file($filePath)) {
            $this->command?->error('ColorSeeder: database/data/colors.json is missing.');

            return;
        }

        $definitions = json_decode((string) file_get_contents($filePath), true);

        if (! is_array($definitions)) {
            $this->command?->error('ColorSeeder: colors.json could not be decoded.');

            return;
        }

        $seeded = 0;
        $skipped = 0;
        $seenCodes = [];

        foreach ($definitions as $row) {
            $code = $this->normalizeCode((string) ($row['code'] ?? ''));

            if ($code === '') {
                $skipped++;
                $this->command?->warn('ColorSeeder: skipping row — missing code.');

                continue;
            }

            if (isset($seenCodes[$code])) {
                $skipped++;
                $this->command?->warn("ColorSeeder: skipping duplicate code {$code} in JSON.");

                continue;
            }

            $enTitle = trim((string) ($row['translations']['en'] ?? ''));
            $arTitle = trim((string) ($row['translations']['ar'] ?? ''));

            if ($enTitle === '' || $arTitle === '') {
                $skipped++;
                $this->command?->warn("ColorSeeder: skipping {$code} — missing en/ar title.");

                continue;
            }

            $color = Color::updateOrCreate(
                ['code' => $code],
                ['code' => $code]
            );

            $color->translateOrNew('en')->title = $enTitle;
            $color->translateOrNew('ar')->title = $arTitle;
            $color->save();

            $seenCodes[$code] = true;
            $seeded++;
        }

        $this->seedStatistics('ColorSeeder', [
            'Definitions in JSON' => count($definitions),
            'Seeded with en+ar titles' => $seeded,
            'Skipped rows' => $skipped,
            'Rows in colors' => Color::count(),
            'Translation rows' => DB::table('color_translations')->count(),
        ]);
    }

    private function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return '';
        }

        return str_starts_with($code, '#') ? $code : '#'.$code;
    }
}
