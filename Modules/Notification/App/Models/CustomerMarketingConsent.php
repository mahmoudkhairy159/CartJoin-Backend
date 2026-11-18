<?php

declare(strict_types=1);

namespace Modules\Notification\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class CustomerMarketingConsent extends Model
{
    use BelongsToCurrentTenant;

    protected $guarded = ['id'];

    protected $casts = ['granted' => 'boolean', 'purpose' => 'integer', 'channel' => 'integer'];
}
