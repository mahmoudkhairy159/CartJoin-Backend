<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Services\Tenancy\IsolationViolationReporter;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class SyntheticIsolationAlertTest extends TestCase
{
    public function test_cross_tenant_success_emits_a_critical_security_alert(): void
    {
        Log::spy();

        app(IsolationViolationReporter::class)->recordSyntheticResult('faq-show', 11, 22, 200);

        Log::shouldHaveReceived('critical')->once()->withArgs(
            static fn (string $message, array $context): bool => $message === 'Cross-tenant isolation synthetic probe unexpectedly succeeded.'
                && $context['security_event'] === 'tenancy.cross_tenant_success'
                && $context['expected_tenant_id'] === 11
                && $context['attempted_tenant_id'] === 22
                && $context['response_status'] === 200,
        );
    }

    public function test_denied_or_same_tenant_results_do_not_alert(): void
    {
        Log::spy();
        $reporter = app(IsolationViolationReporter::class);

        $reporter->recordSyntheticResult('faq-show', 11, 22, 404);
        $reporter->recordSyntheticResult('faq-show', 11, 11, 200);

        Log::shouldNotHaveReceived('critical');
    }
}
