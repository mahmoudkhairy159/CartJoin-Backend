<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, int> */
    private const LICENSE_CLASS_MAP = [
        1 => 4,
        2 => 3,
        3 => 2,
        4 => 1,
        7 => 5,
        8 => 8,
        9 => 7,
    ];

    /** @var array<int, int> */
    private const PLATE_TYPE_MAP = [
        2 => 4,
        3 => 5,
        4 => 3,
        5 => 2,
        6 => 1,
    ];

    public function up(): void
    {
        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->json('license_class_json')->nullable()->after('license_class');
        });

        DB::table('driver_licenses')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $licenseClasses = [];
                    if ($row->license_class !== null) {
                        $mapped = self::LICENSE_CLASS_MAP[(int) $row->license_class] ?? null;
                        if ($mapped !== null) {
                            $licenseClasses = [$mapped];
                        }
                    }

                    $plateTypes = $this->remapPlateTypes($row->plate_type);

                    DB::table('driver_licenses')
                        ->where('id', $row->id)
                        ->update([
                            'license_class_json' => $licenseClasses === [] ? null : json_encode($licenseClasses),
                            'plate_type' => $plateTypes === [] ? null : json_encode(array_values(array_unique($plateTypes))),
                        ]);
                }
            });

        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->dropColumn('license_class');
        });

        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->renameColumn('license_class_json', 'license_class');
        });
    }

    public function down(): void
    {
        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->tinyInteger('license_class_int')->nullable()->after('license_class');
        });

        DB::table('driver_licenses')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $decoded = json_decode((string) $row->license_class, true);
                    $first = is_array($decoded) && $decoded !== [] ? (int) $decoded[0] : null;

                    DB::table('driver_licenses')
                        ->where('id', $row->id)
                        ->update([
                            'license_class_int' => $first,
                        ]);
                }
            });

        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->dropColumn('license_class');
        });

        Schema::table('driver_licenses', function (Blueprint $table) {
            $table->renameColumn('license_class_int', 'license_class');
        });
    }

    /**
     * @return array<int, int>
     */
    private function remapPlateTypes(mixed $plateType): array
    {
        if ($plateType === null || $plateType === '') {
            return [];
        }

        $decoded = is_string($plateType) ? json_decode($plateType, true) : $plateType;
        if (! is_array($decoded)) {
            if (is_numeric($plateType)) {
                $decoded = [(int) $plateType];
            } else {
                return [];
            }
        }

        $mapped = [];
        foreach ($decoded as $value) {
            if (! is_numeric($value)) {
                continue;
            }
            $new = self::PLATE_TYPE_MAP[(int) $value] ?? null;
            if ($new !== null) {
                $mapped[] = $new;
            }
        }

        return $mapped;
    }
};
