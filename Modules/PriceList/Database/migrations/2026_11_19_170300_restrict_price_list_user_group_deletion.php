<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceUserGroupForeignKey('restrict');
    }

    public function down(): void
    {
        $this->replaceUserGroupForeignKey('set null');
    }

    private function replaceUserGroupForeignKey(string $deleteRule): void
    {
        $previous = collect(Schema::getForeignKeys('price_lists'))->first(fn (array $key) =>
            $key['columns'] === ['user_group_id'] && $key['foreign_table'] === 'user_groups');

        if (strtolower($previous['on_delete'] ?? '') === $deleteRule) {
            return;
        }

        $dropByColumns = Schema::getConnection()->getDriverName() === 'sqlite';
        Schema::table('price_lists', function (Blueprint $table) use ($previous, $deleteRule, $dropByColumns): void {
            // A previous deploy may have dropped the key before new DDL failed.
            if ($previous !== null) {
                $table->dropForeign($dropByColumns ? ['user_group_id'] : $previous['name']);
            }

            $table->foreign('user_group_id')->references('id')->on('user_groups')->onDelete($deleteRule);
        });
    }
};
