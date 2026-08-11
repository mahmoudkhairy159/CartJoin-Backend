<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->timestamp('failure_started_at')->nullable()->after('is_active');
            $table->unsignedInteger('consecutive_failures')->default(0)->after('failure_started_at');
            $table->timestamp('disabled_at')->nullable()->after('consecutive_failures');
            $table->timestamp('blocked_at')->nullable()->after('disabled_at');
            $table->foreignId('blocked_by_admin_id')->nullable()->after('blocked_at')->constrained('admins')->nullOnDelete();
            $table->string('block_reason', 500)->nullable()->after('blocked_by_admin_id');
            $table->timestamp('secret_last_rotated_at')->nullable()->after('block_reason');
            $table->index(['is_active', 'failure_started_at']);
            $table->index('blocked_at');
        });

        DB::table('tenant_webhooks')->orderBy('id')->each(function (object $webhook): void {
            if (! is_string($webhook->secret) || $webhook->secret === '') {
                DB::table('tenant_webhooks')->where('id', $webhook->id)->update([
                    'is_active' => 0,
                    'secret' => Crypt::encryptString(bin2hex(random_bytes(32))),
                    'secret_last_rotated_at' => $webhook->updated_at ?? now(),
                ]);

                return;
            }

            try {
                Crypt::decryptString($webhook->secret);
                $encryptedSecret = $webhook->secret;
            } catch (Throwable) {
                $encryptedSecret = Crypt::encryptString($webhook->secret);
            }

            DB::table('tenant_webhooks')->where('id', $webhook->id)->update([
                'secret' => $encryptedSecret,
                'secret_last_rotated_at' => $webhook->updated_at ?? now(),
            ]);
        });

        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->text('secret')->nullable(false)->change();
        });

        // MySQL may back the tenant_webhook_id FK with the composite
        // (tenant_webhook_id, status) index. Add a dedicated FK index first
        // so that composite can be dropped while the status column is rewritten.
        $this->ensureTenantWebhookIdIndex();

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropIndex(['tenant_webhook_id', 'status']);
            $table->dropIndex(['status', 'next_retry_at']);
            $table->unsignedTinyInteger('status_code')->default(1)->after('payload');
        });
        DB::table('tenant_webhook_deliveries')->where('status', 'pending')->update(['status_code' => 1]);
        DB::table('tenant_webhook_deliveries')->where('status', 'delivered')->update(['status_code' => 2]);
        DB::table('tenant_webhook_deliveries')->where('status', 'failed')->update(['status_code' => 3]);
        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn('status');
            $table->renameColumn('status_code', 'status');
            $table->index(['tenant_webhook_id', 'status']);
            $table->index(['status', 'next_retry_at']);
        });

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->unique()->after('id');
            $table->char('event_key', 64)->nullable()->after('tenant_webhook_id');
            $table->unsignedTinyInteger('schema_version')->default(1)->after('event_type');
            $table->timestamp('occurred_at')->nullable()->after('schema_version');
            $table->longText('payload_body')->nullable()->after('payload');
            $table->unsignedBigInteger('signature_timestamp')->nullable()->after('payload_body');
            $table->string('last_error', 1000)->nullable()->after('response_body');
            $table->unsignedInteger('manual_replay_count')->default(0)->after('attempt_count');
            $table->timestamp('first_attempted_at')->nullable()->after('next_retry_at');
            $table->timestamp('exhausted_at')->nullable()->after('delivered_at');
            $table->unique(['tenant_webhook_id', 'event_key']);
            $table->index(['tenant_id', 'status']);
        });

        DB::table('tenant_webhook_deliveries')->orderBy('id')->each(function (object $delivery): void {
            $publicId = (string) Str::uuid();
            $occurredAt = Carbon::parse($delivery->created_at ?? now());
            $data = is_string($delivery->payload) ? json_decode($delivery->payload, true) : $delivery->payload;
            $data = is_array($data) ? $data : [];

            DB::table('tenant_webhook_deliveries')->where('id', $delivery->id)->update([
                'public_id' => $publicId,
                'event_key' => hash('sha256', 'legacy:'.$delivery->id),
                'occurred_at' => $occurredAt,
                'payload_body' => json_encode([
                    'id' => $publicId,
                    'event' => $delivery->event_type,
                    'schema_version' => 1,
                    'occurred_at' => $occurredAt->toIso8601String(),
                    'data' => $data,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'signature_timestamp' => $occurredAt->getTimestamp(),
            ]);
        });

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable(false)->change();
            $table->char('event_key', 64)->nullable(false)->change();
            $table->timestamp('occurred_at')->nullable(false)->change();
            $table->longText('payload_body')->nullable(false)->change();
            $table->unsignedBigInteger('signature_timestamp')->nullable(false)->change();
        });

        Schema::create('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('tenant_webhook_delivery_id');
            $table->foreign('tenant_webhook_delivery_id', 'twda_delivery_id_foreign')
                ->references('id')
                ->on('tenant_webhook_deliveries')
                ->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->unsignedTinyInteger('trigger');
            $table->nullableMorphs('requested_by', 'twda_requested_by_index');
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->text('response_body')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_webhook_delivery_id', 'attempt_number'], 'webhook_attempt_number_unique');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhook_delivery_attempts');

        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->text('secret')->nullable()->change();
        });

        DB::table('tenant_webhooks')->whereNotNull('secret')->orderBy('id')->each(function (object $webhook): void {
            try {
                $plainSecret = Crypt::decryptString((string) $webhook->secret);
            } catch (Throwable) {
                $plainSecret = $webhook->secret;
            }

            DB::table('tenant_webhooks')->where('id', $webhook->id)->update(['secret' => $plainSecret]);
        });

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropUnique(['tenant_webhook_id', 'event_key']);
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropColumn([
                'public_id', 'event_key', 'schema_version', 'occurred_at', 'payload_body',
                'signature_timestamp', 'last_error', 'manual_replay_count',
                'first_attempted_at', 'exhausted_at',
            ]);
        });

        $this->ensureTenantWebhookIdIndex();

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropIndex(['tenant_webhook_id', 'status']);
            $table->dropIndex(['status', 'next_retry_at']);
            $table->string('status_text')->default('pending')->after('payload');
        });

        DB::table('tenant_webhook_deliveries')->where('status', 1)->update(['status_text' => 'pending']);
        DB::table('tenant_webhook_deliveries')->where('status', 2)->update(['status_text' => 'delivered']);
        DB::table('tenant_webhook_deliveries')->whereIn('status', [3, 4, 5])->update(['status_text' => 'failed']);

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn('status');
            $table->renameColumn('status_text', 'status');
            $table->enum('status', ['pending', 'delivered', 'failed'])->default('pending')->change();
            $table->index(['tenant_webhook_id', 'status']);
            $table->index(['status', 'next_retry_at']);
        });

        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->dropForeign(['blocked_by_admin_id']);
            $table->dropIndex(['is_active', 'failure_started_at']);
            $table->dropIndex(['blocked_at']);
            $table->dropColumn([
                'failure_started_at', 'consecutive_failures', 'disabled_at', 'blocked_at',
                'blocked_by_admin_id', 'block_reason', 'secret_last_rotated_at',
            ]);
        });
    }

    private function ensureTenantWebhookIdIndex(): void
    {
        if (Schema::hasIndex('tenant_webhook_deliveries', ['tenant_webhook_id'])) {
            return;
        }

        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->index('tenant_webhook_id');
        });
    }
};
