<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Admin;

use Modules\Cms\App\Traits\RespondsWithEditorialValidationErrors;

/** Block and menu moderation use the editorial error envelope. */
final class EditorialModerationRequest extends ModerationRequest
{
    use RespondsWithEditorialValidationErrors;
}
