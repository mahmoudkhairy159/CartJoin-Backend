<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ApiWelcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_api_index_renders_in_one_response_in_each_language(): void
    {
        foreach ([['ar', 'rtl', 'واجهة المتجر'], ['en', 'ltr', 'Storefront']] as [$locale, $direction, $title]) {
            $page = $this->get('/', ['Accept-Language' => $locale])->assertOk()
                ->assertHeader('Content-Language', $locale)
                ->assertSee('<html lang="'.$locale.'" dir="'.$direction.'">', false)
                ->assertSeeText($title)->assertDontSee('page-loaders')->assertDontSee('<script', false);
            foreach (['user', 'tenant', 'vendor', 'admin'] as $surface) {
                $page->assertSeeText('/api/'.$surface.'/v1/*');
            }
        }
    }
}
