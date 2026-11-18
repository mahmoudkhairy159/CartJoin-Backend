<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_service_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('idempotency_key', 36);
            $table->char('payload_hash', 64);
            $table->char('policy_hash', 64);
            $table->unsignedSmallInteger('dispatch_hours')->nullable();
            $table->json('required_document_types');
            $table->json('required_expiry_types');
            $table->timestamp('published_at');
            $table->foreignId('created_by')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'version'], 'ms_policy_version_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'ms_policy_request_unique');
        });

        Schema::create('marketplace_service_policy_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('service_policy_id');
            $table->foreign('service_policy_id', 'ms_policy_translation_fk')->references('id')->on('marketplace_service_policies')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('title', 120);
            $table->text('body');
            $table->unique(['service_policy_id', 'locale'], 'ms_policy_locale_unique');
        });

        Schema::create('marketplace_policy_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('policy_id')->constrained('marketplace_service_policies')->cascadeOnDelete();
            $table->char('policy_hash', 64);
            $table->foreignId('accepted_by')->nullable()->constrained('vendor_admins')->nullOnDelete();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id', 'policy_id'], 'ms_policy_vendor_acceptance_unique');
        });

        Schema::create('marketplace_order_service_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('policy_id')->nullable()->constrained('marketplace_service_policies')->nullOnDelete();
            $table->foreignId('acceptance_id')->nullable()->constrained('marketplace_policy_acceptances')->nullOnDelete();
            $table->char('policy_hash', 64)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('dispatch_due_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->tinyInteger('dispatch_evidence')->default(1);
            $table->timestamp('cancelled_at')->nullable();
            $table->tinyInteger('cancellation_actor_type')->nullable();
            $table->unsignedBigInteger('cancellation_actor_id')->nullable();
            $table->tinyInteger('monitoring_reason')->default(2);
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id'], 'ms_order_target_unique');
            $table->index(['tenant_id', 'vendor_id', 'dispatch_due_at'], 'ms_dispatch_queue_index');
        });

        Schema::create('marketplace_service_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('vendor_documents')->nullOnDelete();
            $table->string('source_reference', 80)->nullable();
            $table->tinyInteger('kind')->default(4);
            $table->tinyInteger('status')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->string('title', 160);
            $table->text('opening_message');
            $table->timestamp('due_at')->nullable();
            $table->string('idempotency_key', 36);
            $table->char('request_hash', 64);
            $table->foreignId('created_by')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id', 'idempotency_key'], 'ms_case_request_unique');
            $table->unique(['id', 'tenant_id', 'vendor_id'], 'ms_case_scope_unique');
            $table->index(['tenant_id', 'status', 'due_at'], 'ms_case_due_index');
        });

        Schema::create('marketplace_service_case_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('case_id');
            $table->foreign(['case_id', 'tenant_id', 'vendor_id'], 'ms_case_event_scope_fk')->references(['id', 'tenant_id', 'vendor_id'])->on('marketplace_service_cases')->cascadeOnDelete();
            $table->tinyInteger('event_kind');
            $table->tinyInteger('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->tinyInteger('from_status')->nullable();
            $table->tinyInteger('to_status');
            $table->unsignedInteger('result_revision');
            $table->string('idempotency_key', 36);
            $table->char('payload_hash', 64);
            $table->text('note');
            $table->json('changes')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['case_id', 'idempotency_key'], 'ms_case_event_request_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_service_case_events');
        Schema::dropIfExists('marketplace_service_cases');
        Schema::dropIfExists('marketplace_order_service_targets');
        Schema::dropIfExists('marketplace_policy_acceptances');
        Schema::dropIfExists('marketplace_service_policy_translations');
        Schema::dropIfExists('marketplace_service_policies');
    }
};
