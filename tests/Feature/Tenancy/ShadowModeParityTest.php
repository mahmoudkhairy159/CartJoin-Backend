<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Middleware\InitializeCurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class ShadowModeParityTest extends TestCase
{
    public function test_disabled_emergency_switch_is_a_true_no_op(): void
    {
        config(['tenancy.enabled' => false]);
        $context = app(TenantContextInterface::class);
        $request = Request::create('/api/user/v1/catalogue', 'GET');
        $route = new Route(['GET'], 'api/user/v1/catalogue', [
            'uses' => 'Modules\\Product\\App\\Http\\Controllers\\User\\ProductController@index',
            'as' => 'user-api.tenancy-disabled-probe',
        ]);
        $request->setRouteResolver(static fn () => $route);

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
