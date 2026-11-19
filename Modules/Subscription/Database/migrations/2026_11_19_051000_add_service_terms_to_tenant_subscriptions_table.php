<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Enums\SubscriptionStatus;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->timestamp('paid_grace_ends_at')->nullable();
            $table->unsignedBigInteger('terms_revision')->default(0);
        });

        DB::table('tenant_subscriptions')
            ->join('subscription_plans', 'subscription_plans.id', '=', 'tenant_subscriptions.plan_id')
            ->whereIn('tenant_subscriptions.status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::PAST_DUE->value, SubscriptionStatus::SUSPENDED->value])
            ->select('tenant_subscriptions.id', 'tenant_subscriptions.tenant_id', 'tenant_subscriptions.status', 'tenant_subscriptions.plan_id',
                'tenant_subscriptions.trial_ends_at', 'tenant_subscriptions.period_ends_at', 'tenant_subscriptions.grace_ends_at',
                'tenant_subscriptions.exception_invoice_id', 'subscription_plans.grace_days')
            ->chunkById(500, function ($subscriptions): void {
                foreach ($subscriptions as $subscription) {
                    if ($this->isUnconvertedTrial($subscription)) {
                        continue;
                    }
                    DB::table('tenant_subscriptions')->where('tenant_id', $subscription->tenant_id)->where('id', $subscription->id)
                        ->update(['paid_grace_ends_at' => $subscription->grace_ends_at ?? Carbon::parse($subscription->period_ends_at)->addDays((int) $subscription->grace_days)]);
                }
            }, 'tenant_subscriptions.id', 'id');
    }

    private function isUnconvertedTrial(object $subscription): bool
    {
        if ((int) $subscription->status === SubscriptionStatus::ACTIVE->value || $subscription->trial_ends_at !== $subscription->period_ends_at) {
            return false;
        }

        return ! DB::table('subscription_invoices')->where('tenant_id', $subscription->tenant_id)
            ->where('subscription_id', $subscription->id)->where('plan_id', $subscription->plan_id)
            ->where('period_ends_at', $subscription->period_ends_at)->where('status', BillingInvoiceStatus::PAID->value)
            ->when($subscription->exception_invoice_id !== null, fn ($invoices) => $invoices->where('id', '<>', $subscription->exception_invoice_id))
            ->exists();
    }

    public function down(): void
    {
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['paid_grace_ends_at', 'terms_revision']);
        });
    }
};
