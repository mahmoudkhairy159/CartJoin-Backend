<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\App\Enums\OtpPurpose;

return new class extends Migration
{
    /**
     * DATA-001 — `purpose` becomes a non-null tinyInteger backed by
     * OtpPurpose. Existing string values are mapped losslessly; any row with
     * an unsupported/null purpose (never issued by the service, but not
     * previously rejected by the schema) falls back to PasswordReset, the
     * only purpose actually exercised in production.
     */
    public function up(): void
    {
        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->unsignedTinyInteger('purpose_int')->default(OtpPurpose::PasswordReset->value)->after('purpose');
        });

        foreach (OtpPurpose::cases() as $case) {
            DB::table('o_t_ps')->where('purpose', $case->label())->update(['purpose_int' => $case->value]);
        }

        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->dropColumn('purpose');
        });

        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->renameColumn('purpose_int', 'purpose');
        });
    }

    public function down(): void
    {
        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->string('purpose_str', 50)->nullable()->after('purpose');
        });

        foreach (OtpPurpose::cases() as $case) {
            DB::table('o_t_ps')->where('purpose', $case->value)->update(['purpose_str' => $case->label()]);
        }

        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->dropColumn('purpose');
        });

        Schema::table('o_t_ps', function (Blueprint $table) {
            $table->renameColumn('purpose_str', 'purpose');
        });
    }
};
