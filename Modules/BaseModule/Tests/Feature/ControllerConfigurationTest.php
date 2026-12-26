<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ControllerConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public static function protectedLists(): iterable
    {
        yield 'countries' => ['area/countries'];
        yield 'brands' => ['brands'];
        yield 'categories' => ['category/categories'];
        yield 'taxes' => ['taxes'];
    }

    #[DataProvider('protectedLists')]
    public function test_untrusted_configuration_does_not_interrupt_authentication(string $resource): void
    {
        $this->getJson("/api/admin/v1/{$resource}?_config=invalid")->assertUnauthorized();
    }
}
