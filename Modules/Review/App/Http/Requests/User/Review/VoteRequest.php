<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Review\App\Enums\ReviewVoteType;

class VoteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        // The API exposes vote by name (helpful|not_helpful); the enum is
        // int-backed internally, so validate against the lowercased names.
        return [
            'vote' => ['required', 'string', 'in:'.implode(',', array_map('strtolower', ReviewVoteType::getNames()))],
        ];
    }
}
