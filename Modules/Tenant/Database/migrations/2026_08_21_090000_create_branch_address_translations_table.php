<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the two free-text columns of `branch_addresses` — `address` and
 * `label` — into a translations table, matching how `tenant_branches` and
 * `tenants` already store their `name`/`slug`.
 *
 * `phone`, `postal_code`, the coordinates and the geo foreign keys stay on the
 * base table: none of them is language-dependent.
 *
 * Existing rows are copied into every configured locale so no address text is
 * lost — a single-language row simply becomes identical in `en` and `ar` until
 * someone edits it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_address_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_address_id')->constrained('branch_addresses')->cascadeOnDelete();
            $table->string('locale')->index();

            $table->string('address', 5000)->nullable();
            $table->string('label')->nullable();

            $table->unique(['branch_address_id', 'locale']);
        });

        $this->backfillTranslations();

        Schema::table('branch_addresses', function (Blueprint $table) {
            $table->dropColumn(['address', 'label']);
        });
    }

    public function down(): void
    {
        Schema::table('branch_addresses', function (Blueprint $table) {
            $table->string('address')->nullable()->after('phone');
            $table->string('label')->nullable()->after('type');
        });

        $this->restoreColumns();

        Schema::dropIfExists('branch_address_translations');

        // `address` was NOT NULL before this migration; restore that only once
        // the values are back in place.
        Schema::table('branch_addresses', function (Blueprint $table) {
            $table->string('address')->nullable(false)->change();
        });
    }

    /**
     * Copy each existing address row into one translation row per locale.
     */
    private function backfillTranslations(): void
    {
        $locales = $this->locales();

        DB::table('branch_addresses')
            ->select(['id', 'address', 'label'])
            ->orderBy('id')
            ->chunk(500, function ($addresses) use ($locales) {
                $rows = [];

                foreach ($addresses as $address) {
                    foreach ($locales as $locale) {
                        $rows[] = [
                            'branch_address_id' => $address->id,
                            'locale' => $locale,
                            'address' => $address->address,
                            'label' => $address->label,
                        ];
                    }
                }

                if ($rows !== []) {
                    DB::table('branch_address_translations')->insert($rows);
                }
            });
    }

    /**
     * Fold the translations back onto the base table, preferring the
     * application's default locale.
     */
    private function restoreColumns(): void
    {
        $fallback = config('translatable.fallback_locale') ?? config('app.locale', 'en');

        DB::table('branch_address_translations')
            ->orderByRaw('branch_address_id, locale = ? DESC', [$fallback])
            ->chunk(500, function ($translations) use ($fallback) {
                $seen = [];

                foreach ($translations as $translation) {
                    $isFallback = $translation->locale === $fallback;

                    if (isset($seen[$translation->branch_address_id]) && ! $isFallback) {
                        continue;
                    }

                    $seen[$translation->branch_address_id] = true;

                    DB::table('branch_addresses')
                        ->where('id', $translation->branch_address_id)
                        ->update([
                            'address' => $translation->address,
                            'label' => $translation->label,
                        ]);
                }
            });
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        $locales = config('translatable.locales', ['en']);

        return array_values(array_filter($locales, 'is_string'));
    }
};
