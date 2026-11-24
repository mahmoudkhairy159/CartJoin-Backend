<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Subscription\App\Support\ApplicationDuplicateKey;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
            $table->char('duplicate_key', 64)->nullable()->index();
            $table->text('submission_snapshot')->nullable();
            $table->text('correction_message')->nullable();
            $table->unsignedBigInteger('pending_offer_plan_id')->nullable();
            $table->unsignedBigInteger('accepted_offer_plan_id')->nullable();
            $table->unsignedBigInteger('linked_application_id')->nullable();
            $table->uuid('correction_challenge')->nullable();
            $table->string('correction_code_hash')->nullable();
            $table->unsignedTinyInteger('correction_attempts')->default(0);
            $table->timestamp('correction_expires_at')->nullable();
        });
        Schema::create('merchant_application_review_locks', function (Blueprint $table): void {
            $table->char('duplicate_key', 64)->primary();
        });
        Schema::create('merchant_application_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('merchant_applications')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedTinyInteger('status');
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
            $table->unique(['application_id', 'revision'], 'merchant_application_review_revision');
        });

        DB::table('merchant_applications')->select(['id', 'business_name', 'phone'])->chunkById(200, function ($applications): void {
            foreach ($applications as $application) {
                DB::table('merchant_applications')->where('id', $application->id)->update([
                    'duplicate_key' => ApplicationDuplicateKey::make($application->business_name, $application->phone),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_application_reviews');
        Schema::dropIfExists('merchant_application_review_locks');
        Schema::table('merchant_applications', function (Blueprint $table): void {
            $table->dropIndex(['duplicate_key']);
            $table->dropColumn(['revision', 'duplicate_key', 'submission_snapshot', 'correction_message', 'pending_offer_plan_id', 'accepted_offer_plan_id', 'linked_application_id', 'correction_challenge', 'correction_code_hash', 'correction_attempts', 'correction_expires_at']);
        });
    }
};
