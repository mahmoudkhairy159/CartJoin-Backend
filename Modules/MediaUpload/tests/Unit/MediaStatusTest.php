<?php

declare(strict_types=1);

namespace Modules\MediaUpload\Tests\Unit;

use Modules\MediaUpload\App\Enums\MediaStatus;
use Tests\TestCase;

class MediaStatusTest extends TestCase
{
    public function test_status_uses_positive_tiny_integer_values(): void
    {
        $this->assertSame([1, 2, 3, 4], MediaStatus::getValues());
        $this->assertFalse(MediaStatus::isValidValue(0));
        $this->assertTrue(MediaStatus::isValidName('READY'));
        $this->assertFalse(MediaStatus::isValidName('UNKNOWN'));
    }
}
