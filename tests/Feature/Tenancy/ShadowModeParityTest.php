<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Middleware\InitializeCurrentTenant;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class ShadowModeParityTest extends TestCase
{
    public function test_disabled_emergency_switch_is_a_true_no_op(): void
    {
        config(['tenancy.enabled' => false]);
        $context = app(TenantContextInterface::class);
        $request = Request::create('/api/user/v1/catalogue', 'GET');
        $request->setRouteResolver(static fn () => new class
        {
            public function getName(): string
            {
                return 'user-api.tenancy-disabled-probe';
            }

            public function getActionName(): string
            {
                return 'Modules\\Product\\App\\Http\\Controllers\\User\\ProductController@index';
            }
        });

        $response = app(InitializeCurrentTenant::class)->handle(
            $request,
            static fn (): Response => new Response('legacy-path', 200),
        );

        self::assertFalse((bool) config('tenancy.enabled'));
        self::assertSame('legacy-path', $response->getContent());
        self::assertFalse($context->check());
        self::assertNull($context->id());
    }
}
