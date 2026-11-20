<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Unit;

use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Enums\NavigationMenuItemLinkType;
use Tests\TestCase;

/**
 * The lifecycle rules and link-type derivation, independent of HTTP.
 */
class CmsPageStatusTest extends TestCase
{
    public function test_the_enum_values_match_the_migration_column(): void
    {
        $this->assertEquals([1, 2, 3], CmsPageStatus::getValues());
    }

    public function test_only_published_is_publicly_visible(): void
    {
        $this->assertTrue(CmsPageStatus::PUBLISHED->isPubliclyVisible());
        $this->assertFalse(CmsPageStatus::DRAFT->isPubliclyVisible());
        $this->assertFalse(CmsPageStatus::ARCHIVED->isPubliclyVisible());
    }

    public function test_allowed_transitions(): void
    {
        $this->assertTrue(CmsPageStatus::DRAFT->canTransitionTo(CmsPageStatus::PUBLISHED));
        $this->assertTrue(CmsPageStatus::DRAFT->canTransitionTo(CmsPageStatus::ARCHIVED));
        $this->assertTrue(CmsPageStatus::PUBLISHED->canTransitionTo(CmsPageStatus::ARCHIVED));

        // Restore path, so moderated content is not permanently unrecoverable.
        $this->assertTrue(CmsPageStatus::ARCHIVED->canTransitionTo(CmsPageStatus::DRAFT));
    }

    public function test_forbidden_transitions(): void
    {
        $this->assertFalse(CmsPageStatus::ARCHIVED->canTransitionTo(CmsPageStatus::PUBLISHED));
        $this->assertFalse(CmsPageStatus::PUBLISHED->canTransitionTo(CmsPageStatus::DRAFT));
    }

    public function test_validity_helpers(): void
    {
        $this->assertTrue(CmsPageStatus::isValidValue(1));
        $this->assertFalse(CmsPageStatus::isValidValue(99));
        $this->assertTrue(CmsPageStatus::isValidName('PUBLISHED'));
        $this->assertFalse(CmsPageStatus::isValidName('LIVE'));
    }

    public function test_link_type_is_derived_from_the_stored_columns(): void
    {
        $this->assertSame(
            NavigationMenuItemLinkType::CMS_PAGE,
            NavigationMenuItemLinkType::resolveFor(NavigationMenuItemLinkType::CMS_PAGE->value, null),
        );
        $this->assertSame(
            NavigationMenuItemLinkType::CATEGORY,
            NavigationMenuItemLinkType::resolveFor(NavigationMenuItemLinkType::CATEGORY->value, null),
        );
        $this->assertSame(
            NavigationMenuItemLinkType::EXTERNAL,
            NavigationMenuItemLinkType::resolveFor(null, 'https://example.test'),
        );
        $this->assertSame(
            NavigationMenuItemLinkType::NONE,
            NavigationMenuItemLinkType::resolveFor(null, null),
        );
    }

    public function test_only_entity_backed_types_are_storable(): void
    {
        $this->assertEquals(
            [
                NavigationMenuItemLinkType::CMS_PAGE->value,
                NavigationMenuItemLinkType::CATEGORY->value,
                NavigationMenuItemLinkType::PRODUCT->value,
            ],
            NavigationMenuItemLinkType::storableEntityTypes(),
        );
    }
}
