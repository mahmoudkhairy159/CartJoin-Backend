<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use Illuminate\Database\Eloquent\Model;

final class SettingRevisionHead extends Model
{
    public $timestamps = false;

    protected $fillable = ['scope_key', 'tenant_id', 'revision'];

    protected $casts = ['revision' => 'integer'];
}
